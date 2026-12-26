<?php

namespace App\Services\OnlineQuiz;

use App\Exceptions\BusinessException;
use App\Models\{AuditLog, ExamAttempt, ExamQuestion, Institution, OnlineExam, PlatformSetting, SmsCreditTransaction, User};
use App\Notifications\GeneralNotification;
use App\Support\Money;
use App\Support\Tenancy;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// D247 OQZ.1: the rules of an online exam - pages, the server clock, locking, marking (timed scoring with whole marks rounded half up),
// finishing an attempt when its time is over, ranks, and the one-off camera fee from the central wallet on publishing.
class OnlineExamService
{
    public const EXAM_GRACE = 60;   // seconds after the exam's own end (D247 (5))
    public const ANSWER_GRACE = 2;  // seconds for the network in timed scoring and page locks (D247 (12))
    public const FEE_KEYS = ['photo' => 'online_quiz_photo_fee', 'video' => 'online_quiz_video_fee'];

    /** the question order of one attempt: id order, or a stable per-attempt shuffle */
    public function order(OnlineExam $e, ExamAttempt $a, Collection $questions): array
    {
        $ids = $questions->pluck('id')->all();
        if ($e->shuffle_questions) usort($ids, fn ($x, $y) => strcmp(md5($a->id . ':' . $x), md5($a->id . ':' . $y)));
        return $ids;
    }

    /** list of pages, each a list of question ids */
    public function pages(OnlineExam $e, ExamAttempt $a, Collection $questions): array
    {
        $order = $this->order($e, $a, $questions);
        $per = $e->questions_per_page && $e->questions_per_page > 0 ? $e->questions_per_page : max(1, count($order));
        return array_chunk($order, $per);
    }

    /** the moment the attempt closes: start + duration or the exam's end, whichever is first */
    public function deadline(ExamAttempt $a, OnlineExam $e): Carbon
    {
        return $a->started_at->copy()->addMinutes($e->duration_minutes)->min($e->end_time);
    }

    public function closed(ExamAttempt $a, OnlineExam $e): bool
    {
        return now()->greaterThan($this->deadline($a, $e)->copy()->addSeconds(self::EXAM_GRACE));
    }

    /** a page's own end with auto_advance (sum of its questions' times), else null */
    public function pageEnd(OnlineExam $e, ExamAttempt $a, int $page, array $pageIds, Collection $byId): ?Carbon
    {
        $served = $a->answers['served'][(string) $page] ?? null;
        if (!$e->auto_advance || !$served) return null;
        return Carbon::parse($served)->addSeconds(array_sum(array_map(fn ($id) => (int) $byId[$id]->time_limit_seconds, $pageIds)));
    }

    public function pageLocked(OnlineExam $e, ExamAttempt $a, int $page, array $pageIds, Collection $byId): bool
    {
        if ($e->no_back && $page < (int) ($a->answers['max_page'] ?? 1)) return true;
        $end = $this->pageEnd($e, $a, $page, $pageIds, $byId);
        return $end !== null && now()->greaterThan($end->copy()->addSeconds(self::ANSWER_GRACE));
    }

    /** marks of one question for one answer entry */
    public function marksFor(OnlineExam $e, ExamQuestion $q, ?array $entry, ?string $servedAt): int
    {
        if (!$entry || ($entry['a'] ?? '') === '') return 0;
        if ($q->type === 'short_answer') return (int) ($entry['marks'] ?? 0);
        if (mb_strtolower(trim((string) $entry['a'])) !== mb_strtolower(trim($q->correct_answer))) return 0;
        $max = (int) $q->marks;
        if (!$e->timed_scoring) return $max;
        $limit = (int) $q->time_limit_seconds;
        if ($limit <= 0 || !$servedAt || empty($entry['at'])) return 0;
        $secs = max(0, Carbon::parse($servedAt)->diffInSeconds(Carbon::parse($entry['at'])) - self::ANSWER_GRACE);
        $secs = (int) floor($secs);
        if ($secs > $limit) return 0;
        $min = (int) ($q->min_marks ?? 0);
        $num = ($max - $min) * ($limit - $secs);
        return $min + intdiv(2 * $num + $limit, 2 * $limit);   // min + (max - min) x (1 - t / limit), half up
    }

    /** score the attempt and close it (submit, or the clock ran out); short answers wait for the teacher */
    public function finish(ExamAttempt $a, OnlineExam $e, bool $byClock = false): ExamAttempt
    {
        if ($a->status !== 'in_progress') return $a;
        $end = $byClock ? $this->deadline($a, $e) : now()->min($this->deadline($a, $e)->copy()->addSeconds(self::EXAM_GRACE));
        $questions = $e->questions()->get();
        $a->forceFill(['submitted_at' => $end, 'time_taken_seconds' => max(0, (int) $a->started_at->diffInSeconds($end)),
            'status' => $questions->contains('type', 'short_answer') ? 'submitted' : 'graded'] + $this->score($a, $e, $questions))->save();
        return $a;
    }

    public function score(ExamAttempt $a, OnlineExam $e, ?Collection $questions = null): array
    {
        $questions ??= $e->questions()->get();
        $byId = $questions->keyBy('id');
        $served = [];
        foreach ($this->pages($e, $a, $questions) as $i => $ids) foreach ($ids as $id) $served[$id] = $a->answers['served'][(string) ($i + 1)] ?? null;
        $score = 0;
        foreach ($byId as $id => $q) $score += $this->marksFor($e, $q, $a->answers['q'][(string) $id] ?? null, $served[$id] ?? null);
        $total = (int) $questions->sum('marks');
        return ['score' => $score, 'percentage' => $total > 0 ? self::percent($score, $total) : '0.00'];
    }

    public static function percent(int $score, int $total): string
    {
        $bp = intdiv(2 * $score * 10000 + $total, 2 * $total);   // hundredths of a percent, half up
        return sprintf('%d.%02d', intdiv($bp, 100), $bp % 100);
    }

    /** every attempt whose time is over is closed before anyone reads results */
    public function closeExpired(OnlineExam $e): void
    {
        ExamAttempt::where('online_exam_id', $e->id)->where('status', 'in_progress')->get()
            ->each(fn ($a) => $this->closed($a, $e) ? $this->finish($a, $e, true) : null);
    }

    /** finished attempts ranked: score high to low, then time taken short to long */
    public function ranked(OnlineExam $e): Collection
    {
        return ExamAttempt::with('student.user:id,name')->where('online_exam_id', $e->id)->whereIn('status', ['submitted', 'graded'])->get()
            ->sortBy([['score', 'desc'], ['time_taken_seconds', 'asc'], ['id', 'asc']])->values();
    }

    public function resultVisible(OnlineExam $e, ExamAttempt $a): bool
    {
        return in_array($a->status, ['submitted', 'graded'], true) && ($e->show_result_instantly || now()->greaterThan($e->end_time));
    }

    /** publish: checks, the camera fee from the central wallet (D218), one in-app notice to each student and parent */
    public function publish(OnlineExam $e, User $by): OnlineExam
    {
        $questions = $e->questions()->get();
        if ($e->status !== 'draft') throw new BusinessException('already published', 'oe_already_published', 422);
        if ($questions->isEmpty()) throw new BusinessException('no questions', 'oe_no_questions', 422);
        if (!$e->end_time->greaterThan(now()) || !$e->end_time->greaterThan($e->start_time)) throw new BusinessException('the window is over or wrong', 'oe_bad_window', 422);
        if ($e->timed_scoring && $questions->contains(fn ($q) => $q->type === 'short_answer' || !$q->time_limit_seconds || $q->min_marks === null || $q->min_marks > $q->marks)) {
            throw new BusinessException('timed scoring needs mcq / true-false questions with time and lowest marks', 'oe_timed_incomplete', 422);
        }
        if ($e->auto_advance && $questions->contains(fn ($q) => !$q->time_limit_seconds)) throw new BusinessException('every question needs a time', 'oe_time_missing', 422);

        DB::transaction(function () use ($e, $by, $questions) {
            $fee = $e->proctor_mode !== 'none' ? Money::toPaisa((string) (PlatformSetting::read(self::FEE_KEYS[$e->proctor_mode], '0') ?? '0')) : 0;
            if ($fee > 0) {
                $locked = Institution::whereKey(Tenancy::current()->id)->lockForUpdate()->first();
                $balance = Money::toPaisa((string) $locked->sms_balance);
                if ($fee > $balance) throw new BusinessException('the wallet balance is too low', 'wallet_balance_too_low', 422);
                $locked->forceFill(['sms_balance' => Money::format($balance - $fee)])->save();
                SmsCreditTransaction::create(['type' => 'online_quiz', 'amount' => Money::format(-$fee), 'balance_after' => Money::format($balance - $fee),
                    'reference' => "online_exam:{$e->id}", 'created_by' => $by->id]);
            }
            $e->forceFill(['status' => 'published', 'total_marks' => (int) $questions->sum('marks'), 'charged_amount' => $fee > 0 ? Money::format($fee) : null])->save();
            AuditLog::record('online_exam.published', $e, ['charged' => Money::format($fee)]);
        });

        $users = [];
        foreach ($e->audience()->with(['user', 'parents'])->get() as $s) foreach (array_filter([$s->user, ...$s->parents]) as $u) $users[$u->id] = $u;
        $body = __('online_quiz.published_body', ['title' => $e->title, 'time' => $e->start_time->format('d/m/Y H:i')]);
        foreach ($users as $u) $u->notify(new GeneralNotification(__('online_quiz.published_title'), $body, 'online_exam_published', ['online_exam_id' => $e->id]));
        return $e->fresh();
    }

    /** draft / scheduled / live / ended for the screens (the stored status stays draft or published) */
    public static function state(OnlineExam $e): string
    {
        if ($e->status === 'draft') return 'draft';
        if (now()->lessThan($e->start_time)) return 'scheduled';
        return now()->greaterThan($e->end_time) ? 'ended' : 'live';
    }
}
