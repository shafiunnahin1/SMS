<?php

namespace App\Http\Controllers\OnlineQuiz;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Models\{ExamAttempt, OnlineExam, Student};
use App\Services\OnlineQuiz\OnlineExamService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// D247 OQZ.1: the student sits an online exam once - start, ask for a page (the server notes when it was sent; no way back and a
// page's own time are enforced here), save answers as they go (a locked page's answers are refused), note full-screen exits, submit;
// whatever is saved counts when the time runs out. Correct answers never leave the server before the result may be shown. A parent
// sees the child's exams and results.
class OnlineExamAttemptController extends Controller
{
    public function __construct(private OnlineExamService $svc) {}

    /** GET /student/online-exams */
    public function mine(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->listFor($this->student($request))]);
    }

    /** GET /parent/children/{id}/online-exams */
    public function child(Request $request, int $id)
    {
        $s = Student::whereKey($id)->whereHas('parents', fn ($q) => $q->whereKey($request->user()->id))->firstOrFail();
        return response()->json(['success' => true, 'data' => $this->listFor($s)]);
    }

    /** POST /online-exams/{id}/start - once; an unfinished attempt is resumed */
    public function start(Request $request, int $id)
    {
        $s = $this->student($request);
        $e = $this->examFor($s, $id);
        $a = ExamAttempt::where('online_exam_id', $e->id)->where('student_id', $s->id)->first();
        if ($a && $a->status === 'in_progress' && $this->svc->closed($a, $e)) $this->svc->finish($a, $e, true);
        if ($a && $a->status !== 'in_progress') throw new BusinessException('already sat', 'oe_already_sat', 422);
        if (!$a) {
            if (now()->lessThan($e->start_time)) throw new BusinessException('not started yet', 'oe_not_open', 422);
            if (now()->greaterThan($e->end_time)) throw new BusinessException('the exam is over', 'oe_over', 422);
            $a = DB::transaction(fn () => ExamAttempt::firstOrCreate(['online_exam_id' => $e->id, 'student_id' => $s->id],
                ['started_at' => now(), 'status' => 'in_progress', 'answers' => ['q' => (object) [], 'served' => (object) [], 'max_page' => 1], 'proctor_events' => []]));
        }
        $questions = $e->questions()->get();
        $pages = $this->svc->pages($e, $a, $questions);
        $page = max(1, (int) ($a->answers['max_page'] ?? 1));
        return response()->json(['success' => true, 'data' => ['attempt_id' => $a->id, 'pages' => count($pages), 'questions' => count($questions),
            'deadline' => $this->svc->deadline($a, $e)->toIso8601String(), 'server_time' => now()->toIso8601String(),
            'settings' => array_intersect_key(OnlineExamController::row($e), array_flip(['title', 'timed_scoring', 'questions_per_page', 'auto_advance', 'no_back', 'require_fullscreen', 'proctor_mode', 'duration_minutes'])),
            'recordings_next' => (int) $a->recordings()->max('sequence') + 1,   // D247 OQZ.4: a resumed attempt goes on numbering its camera parts
            'page' => $this->serve($e, $a, $page, $questions, $pages)]]);
    }

    /** POST /online-exams/{id}/page {page} */
    public function page(Request $request, int $id)
    {
        [$e, $a] = $this->open($request, $id);
        $f = $request->validate(['page' => 'required|integer|min:1']);
        $questions = $e->questions()->get();
        $pages = $this->svc->pages($e, $a, $questions);
        if ($f['page'] > count($pages)) abort(404);
        if ($e->no_back && $f['page'] < (int) ($a->answers['max_page'] ?? 1)) throw new BusinessException('no way back', 'oe_no_back', 422);
        return response()->json(['success' => true, 'data' => $this->serve($e, $a, $f['page'], $questions, $pages)]);
    }

    /** POST /online-exams/{id}/answers {answers: {question id: answer}} - saves what is allowed; returns the refused ids */
    public function save(Request $request, int $id)
    {
        [$e, $a] = $this->open($request, $id);
        $f = $request->validate(['answers' => 'required|array|max:500', 'answers.*' => 'nullable|string|max:2000']);
        $questions = $e->questions()->get();
        $byId = $questions->keyBy('id');
        $pageOf = [];
        $pages = $this->svc->pages($e, $a, $questions);
        foreach ($pages as $i => $ids) foreach ($ids as $qid) $pageOf[$qid] = $i + 1;
        $answers = $a->answers ?? [];
        $answers['q'] = (array) ($answers['q'] ?? []);
        $locked = [];
        foreach ($f['answers'] as $qid => $value) {
            $qid = (int) $qid;
            $p = $pageOf[$qid] ?? null;
            if (!$p || !isset(((array) ($answers['served'] ?? []))[(string) $p]) || $this->svc->pageLocked($e, $a, $p, $pages[$p - 1], $byId) || !$this->valid($byId[$qid], $value)) { $locked[] = $qid; continue; }
            $answers['q'][(string) $qid] = ['a' => (string) ($value ?? ''), 'at' => now()->toIso8601String()];
        }
        $a->answers = $answers;
        $a->save();
        return response()->json(['success' => true, 'data' => ['saved' => count($f['answers']) - count($locked), 'refused' => $locked, 'server_time' => now()->toIso8601String()]]);
    }

    /** POST /online-exams/{id}/events {type} - full screen / page exits for the examiner (at most 500) */
    public function event(Request $request, int $id)
    {
        [, $a] = $this->open($request, $id);
        $f = $request->validate(['type' => 'required|in:fullscreen_exit,fullscreen_return,page_hidden,page_visible']);
        $events = $a->proctor_events ?? [];
        if (count($events) < 500) $events[] = ['type' => $f['type'], 'at' => now()->toIso8601String()];
        $a->forceFill(['proctor_events' => $events])->save();
        return response()->json(['success' => true, 'data' => ['count' => count($events)]]);
    }

    /** POST /online-exams/{id}/submit */
    public function submit(Request $request, int $id)
    {
        $s = $this->student($request);
        $e = $this->examFor($s, $id);
        $a = ExamAttempt::where('online_exam_id', $e->id)->where('student_id', $s->id)->firstOrFail();
        $a = $this->svc->finish($a, $e);
        return response()->json(['success' => true, 'message' => __('online_quiz.submitted'), 'data' => $this->result($e, $a)]);
    }

    /** GET /online-exams/{id}/my-result */
    public function myResult(Request $request, int $id)
    {
        $s = $this->student($request);
        $e = $this->examFor($s, $id);
        $a = ExamAttempt::where('online_exam_id', $e->id)->where('student_id', $s->id)->firstOrFail();
        if ($a->status === 'in_progress' && $this->svc->closed($a, $e)) $this->svc->finish($a, $e, true);
        return response()->json(['success' => true, 'data' => $this->result($e, $a->fresh())]);
    }

    // ---- helpers ----

    private function student(Request $request): Student
    {
        return Student::where('user_id', $request->user()->id)->firstOrFail();
    }

    /** a published exam of the student's own program / batch */
    private function examFor(Student $s, int $id): OnlineExam
    {
        $e = OnlineExam::where('status', 'published')->findOrFail($id);
        if (!$e->audience()->whereKey($s->id)->exists()) abort(404);
        return $e;
    }

    /** the caller's attempt, still open */
    private function open(Request $request, int $id): array
    {
        $s = $this->student($request);
        $e = $this->examFor($s, $id);
        $a = ExamAttempt::where('online_exam_id', $e->id)->where('student_id', $s->id)->firstOrFail();
        if ($a->status !== 'in_progress') throw new BusinessException('already submitted', 'oe_already_sat', 422);
        if ($this->svc->closed($a, $e)) { $this->svc->finish($a, $e, true); throw new BusinessException('the time is over', 'oe_time_over', 422); }
        return [$e, $a];
    }

    /** send one page: note when it was first sent; the questions without answers or explanations */
    private function serve(OnlineExam $e, ExamAttempt $a, int $page, Collection $questions, array $pages): array
    {
        $answers = $a->answers ?? [];
        $served = (array) ($answers['served'] ?? []);
        if (!isset($served[(string) $page])) { $served[(string) $page] = now()->toIso8601String(); $answers['served'] = $served; }
        $answers['max_page'] = max((int) ($answers['max_page'] ?? 1), $page);
        $a->answers = $answers;
        $a->save();
        $byId = $questions->keyBy('id');
        $ids = $pages[$page - 1];
        $end = $this->svc->pageEnd($e, $a, $page, $ids, $byId);
        $saved = (array) ($answers['q'] ?? []);
        return ['number' => $page, 'of' => count($pages), 'served_at' => $served[(string) $page], 'ends_at' => $end?->toIso8601String(),
            'locked' => $this->svc->pageLocked($e, $a, $page, $ids, $byId), 'can_back' => !$e->no_back && $page > 1,
            'questions' => array_map(fn ($id) => ['id' => $id, 'question' => $byId[$id]->question, 'type' => $byId[$id]->type, 'options' => $byId[$id]->options,
                'marks' => $byId[$id]->marks, 'min_marks' => $byId[$id]->min_marks, 'time_limit_seconds' => $byId[$id]->time_limit_seconds,
                'answer' => ((array) ($saved[(string) $id] ?? []))['a'] ?? null], $ids)];
    }

    private function valid($q, ?string $value): bool
    {
        if ($value === null || $value === '') return true;
        return match ($q->type) {
            'mcq' => in_array(strtoupper($value), array_slice(['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'], 0, count($q->options ?? [])), true),
            'true_false' => in_array(strtolower($value), ['true', 'false'], true),
            default => true,
        };
    }

    /** the attempt's result; the score and answers only once the result may be shown; the own rank only */
    private function result(OnlineExam $e, ExamAttempt $a): array
    {
        $out = ['exam_id' => $e->id, 'title' => $e->title, 'status' => $a->status, 'submitted_at' => $a->submitted_at?->toIso8601String(), 'visible' => false,
            'result_at' => $e->show_result_instantly ? null : $e->end_time->toIso8601String()];
        if (!$this->svc->resultVisible($e, $a)) return $out;
        $ranked = $this->svc->ranked($e)->pluck('id')->values();
        $total = (int) $e->questions()->sum('marks');
        return ['visible' => true, 'score' => $a->score, 'total_marks' => $total, 'percentage' => $a->percentage, 'passed' => $a->status === 'graded' ? $a->score >= (int) $e->pass_marks : null,
            'rank' => $ranked->search($a->id) === false ? null : $ranked->search($a->id) + 1, 'of' => $ranked->count(), 'time_taken_seconds' => $a->time_taken_seconds,
            'answers' => OnlineExamQuestionController::review($e, $a, $this->svc)] + $out;
    }

    /** the published exams of a student's enrollments with the own attempt state */
    private function listFor(Student $s): Collection
    {
        $en = $s->activeEnrollments()->get(['program_id', 'batch_id']);
        if ($en->isEmpty()) return collect();
        $exams = OnlineExam::with('subject:id,name')->where('status', 'published')->where(function ($q) use ($en) {
            foreach ($en as $x) $q->orWhere(fn ($w) => $w->where('program_id', $x->program_id)->where(fn ($b) => $b->whereNull('batch_id')->orWhere('batch_id', $x->batch_id)));
        })->orderByDesc('start_time')->limit(200)->get();
        $attempts = ExamAttempt::where('student_id', $s->id)->whereIn('online_exam_id', $exams->pluck('id'))->get()->keyBy('online_exam_id');
        return $exams->map(function ($e) use ($attempts) {
            $a = $attempts[$e->id] ?? null;
            if ($a && $a->status === 'in_progress' && $this->svc->closed($a, $e)) $a = $this->svc->finish($a, $e, true);
            $show = $a && $this->svc->resultVisible($e, $a);
            return ['id' => $e->id, 'title' => $e->title, 'subject' => $e->subject?->name, 'start_time' => $e->start_time->toIso8601String(), 'end_time' => $e->end_time->toIso8601String(),
                'duration_minutes' => $e->duration_minutes, 'state' => OnlineExamService::state($e), 'attempt' => $a?->status, 'camera' => $e->proctor_mode !== 'none',
                'require_fullscreen' => (bool) $e->require_fullscreen, 'score' => $show ? $a->score : null, 'percentage' => $show ? $a->percentage : null, 'total_marks' => $e->total_marks];
        })->values();
    }
}
