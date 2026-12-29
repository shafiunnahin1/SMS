<?php

namespace App\Services\Learner;

use App\Exceptions\BusinessException;
use App\Http\Controllers\QuestionBank\QbStudentController;
use App\Models\{AuditLog, Institution, PortalPageSetting, QbClassLevel, QbQuestion, QbQuestionComment, QbQuestionCommentReport, QbUnlock, User};
use App\Services\Notifications\Bell;
use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\{DB, RateLimiter};

/**
 * D387 (3) QBL.3: comments on a question, shared by the students and teachers of all institutions. This is the ONE place that reads comments
 * across institutions (anyInstitution). What leaves it about a writer of another institution is the role and, for a student, the platform
 * class - never a name, an institution or an id. Self-registered students share one institution without knowing each other, so among them
 * the name is left out too. Every write runs in the tenant of the row it writes.
 * D389 QBL.4: the platform's people (the Super Admin, moderators, and a writer on the own questions) read the comments and answer them. An
 * answer is a row with author_role 'platform' in the institution of the comment it answers, and reaches every reader without a name.
 */
class QuestionComments
{
    public const PER_DAY = 30;
    public const REPORTS = 3;
    public const LENGTH = 1000;
    public const TEAM = 'platform';
    private const PAGE = 20;
    private const REPLIES = 100;

    public function __construct(private StudentPackService $packs) {}

    /** the institution's own switch (settings.qb_comments); on until the admin turns it off */
    public static function on(?Institution $i = null): bool
    {
        return (($i ?? Tenancy::current())?->settings ?? [])['qb_comments'] ?? true;
    }

    /** the question, when this person may read its comments: only one whose answer is open to them, as a comment may give the answer away */
    public function question(User $user, int $id): QbQuestion
    {
        if (!self::on()) throw new BusinessException(__('errors.qb_comments_off'), 'qb_comments_off', 403);
        $q = $user->role === 'student' ? $this->packs->visible($user)->findOrFail($id) : QbQuestion::findOrFail($id);
        $open = $user->role === 'student' ? app(QbStudentController::class)->owned($user, 'question', [$q->id]) !== []
            : QbUnlock::where('item_type', 'question')->where('item_id', $q->id)->exists();
        if (!$open) throw new BusinessException(__('errors.qb_comments_locked'), 'qb_comments_locked', 403);
        return $q;
    }

    /** question id => how many comments and replies can be read there; [] while comments are off */
    public function counts(array $questionIds): array
    {
        if (!$questionIds || !self::on()) return [];
        $found = $this->shown()->whereIn('qb_question_id', $questionIds)->whereNotNull('body')->selectRaw('qb_question_id, count(*) as n')->groupBy('qb_question_id')->pluck('n', 'qb_question_id');
        return collect($questionIds)->mapWithKeys(fn ($id) => [$id => (int) ($found[$id] ?? 0)])->all();
    }

    /** a page of the newest comments, each with its replies, the oldest first */
    public function page(User $user, QbQuestion $q, int $page): array
    {
        $top = $this->shown($user)->where('qb_question_id', $q->id)->whereNull('parent_id')
            ->where(fn ($w) => $w->whereNotNull('body')->orWhereIn('id', $this->shown($user)->whereNotNull('parent_id')->where('qb_question_id', $q->id)->select('parent_id')))
            ->orderByDesc('id')->paginate(self::PAGE, ['*'], 'page', $page);
        $replies = $this->shown($user)->whereIn('parent_id', collect($top->items())->pluck('id'))->orderBy('id')->get()->groupBy('parent_id')->map(fn ($g) => $g->take(self::REPLIES));
        $rows = collect($top->items())->concat($replies->flatten(1));
        $about = $this->about($user, $rows);
        return ['data' => collect($top->items())->map(fn ($c) => $about($c) + ['replies' => ($replies[$c->id] ?? collect())->map($about)->values()->all()])->values()->all(),
            'meta' => ['current_page' => $top->currentPage(), 'last_page' => $top->lastPage(), 'total' => $top->total()]];
    }

    public function write(User $user, QbQuestion $q, string $body, ?int $parentId): array
    {
        $body = self::text($body);
        $parent = null;
        if ($parentId) {
            $to = $this->shown()->where('qb_question_id', $q->id)->whereNotNull('body')->findOrFail($parentId);
            $parent = $to->parent_id ?? $to->id;                                  // one level: a reply to a reply stands under the same comment
            if ($parent !== $to->id) $this->shown()->findOrFail($parent);
        }
        $key = 'qb-comments:' . $user->id . ':' . now('Asia/Dhaka')->toDateString();   // counts what was written, so deleting does not give a new turn
        if (RateLimiter::hit($key, 86400) > self::PER_DAY) throw new BusinessException(__('errors.qb_comments_day', ['n' => self::PER_DAY]), 'qb_comments_day', 429);
        $c = QbQuestionComment::create(['user_id' => $user->id, 'qb_question_id' => $q->id, 'parent_id' => $parent, 'body' => $body,
            'author_role' => $user->role === 'student' ? 'student' : 'teacher',
            'qb_class_level_id' => $user->role === 'student' ? app(QbStudentController::class)->myClass($user) : null]);
        return $this->about($user, collect([$c]))($c) + ['replies' => []];
    }

    /** the writer takes an own comment away */
    public function delete(User $user, int $id): void
    {
        self::remove(QbQuestionComment::where('user_id', $user->id)->findOrFail($id));
    }

    /** D389 (2) QBL.4: the comments for the platform's people, a comment with its replies as one, the one written to last first. `waiting`: only
     *  those nobody of the platform has answered. Of a commenter they get the role and the class, also the Super Admin */
    public function forTeam(User $by, bool $waiting, int $page): array
    {
        $ofPeople = fn () => $this->shown()->where('author_role', '!=', self::TEAM)->whereNotNull('body');
        $threads = fn () => $this->shown()->whereNull('parent_id')->where('author_role', '!=', self::TEAM)
            ->where(fn ($w) => $w->whereNotNull('body')->orWhereIn('id', $ofPeople()->whereNotNull('parent_id')->select('parent_id')))
            ->when($by->role === 'content_writer', fn ($q) => $q->whereIn('qb_question_id', QbQuestion::where('created_by', $by->id)->select('id')));
        $open = fn () => $threads()->whereNotIn('id', QbQuestionComment::anyInstitution()->where('author_role', self::TEAM)->whereNotNull('parent_id')->select('parent_id'));
        $last = "(select max(r.id) from qb_question_comments r where r.parent_id = qb_question_comments.id and r.author_role <> '" . self::TEAM . "')";
        $top = ($waiting ? $open() : $threads())->orderByRaw("greatest(id, coalesce($last, 0)) desc")->paginate(self::PAGE, ['*'], 'page', $page);
        $replies = $this->shown()->whereIn('parent_id', collect($top->items())->pluck('id'))->orderBy('id')->get()->groupBy('parent_id');
        $rows = collect($top->items())->concat($replies->flatten(1));
        $classes = QbClassLevel::whereIn('id', $rows->pluck('qb_class_level_id')->filter()->unique())->get(['id', 'name_bn', 'name_en'])->keyBy('id');
        $questions = QbQuestion::whereIn('id', $rows->pluck('qb_question_id')->unique())->get(['id', 'question_text'])->keyBy('id');
        $about = fn ($c) => $c->body === null ? ['id' => $c->id, 'removed' => true] : ['id' => $c->id, 'removed' => false, 'body' => $c->body, 'role' => $c->author_role,
            'class' => $classes->get($c->qb_class_level_id)?->only(['name_bn', 'name_en']), 'mine' => (int) $c->user_id === $by->id, 'created_at' => $c->created_at?->toIso8601String()];
        return ['data' => collect($top->items())->map(fn ($c) => $about($c) + ['question' => $questions->get($c->qb_question_id)?->only(['id', 'question_text']),
            'replies' => ($replies[$c->id] ?? collect())->map($about)->values()->all()])->values()->all(),
            'meta' => ['current_page' => $top->currentPage(), 'last_page' => $top->lastPage(), 'total' => $top->total(), 'waiting' => $open()->count()]];
    }

    /** D389 (1), (5), (7): the platform answers a comment. The row stands in that comment's institution; the commenter is told by the bell and a push */
    public function answer(User $by, int $id, string $body): void
    {
        $to = $this->shown()->whereNotNull('body')->where('author_role', '!=', self::TEAM)
            ->when($by->role === 'content_writer', fn ($q) => $q->whereIn('qb_question_id', QbQuestion::where('created_by', $by->id)->select('id')))->findOrFail($id);
        $top = $to->parent_id ?? $to->id;
        if ($top !== $to->id) $this->shown()->findOrFail($top);
        $body = self::text($body);
        Tenancy::as(Institution::findOrFail($to->institution_id), fn () => DB::transaction(function () use ($by, $to, $top, $body) {
            $row = QbQuestionComment::create(['user_id' => $by->id, 'qb_question_id' => $to->qb_question_id, 'parent_id' => $top, 'body' => $body, 'author_role' => self::TEAM]);
            if (!$to->user_id || !self::on() || ($to->author_role === 'student' && PortalPageSetting::where('portal', 'student')->where('page_key', 'question-bank')->value('mode') === 'off')) return;
            app(Bell::class)->later([(int) $to->user_id], 'qb_comment_reply', 'bell.qb_comment_reply', [], ['question_id' => (int) $to->qb_question_id], "qb-comment-reply:{$row->id}");
        }));
    }

    /** a person of the platform takes an own answer away */
    public function withdraw(User $by, int $id): void
    {
        $c = QbQuestionComment::anyInstitution()->where('author_role', self::TEAM)->where('user_id', $by->id)->findOrFail($id);
        Tenancy::as(Institution::findOrFail($c->institution_id), fn () => self::remove($c));
    }

    /** the row goes, and the platform's answers with it (D389 (7)); with replies of others under it only the writer and the text go, so the
     *  replies still make sense */
    private static function remove(QbQuestionComment $c): void
    {
        DB::transaction(function () use ($c) {
            $c = QbQuestionComment::whereKey($c->id)->lockForUpdate()->first();
            if (!$c) return;
            if (self::answeredByOthers($c->id)) {
                $c->update(['user_id' => null, 'body' => null, 'qb_class_level_id' => null]);
                return;
            }
            $parent = $c->parent_id;
            self::dropAnswers($c->id);
            $c->delete();
            // a comment taken away earlier goes with its last reply
            $empty = $parent ? QbQuestionComment::anyInstitution()->whereKey($parent)->whereNull('body')->first() : null;
            if ($empty && !self::answeredByOthers($parent)) {
                self::dropAnswers($parent);
                Tenancy::as(Institution::findOrFail($empty->institution_id), fn () => QbQuestionComment::whereKey($empty->id)->delete());
            }
        });
    }

    /** someone who is not of the platform replied to it */
    private static function answeredByOthers(int $id): bool
    {
        return QbQuestionComment::anyInstitution()->where('parent_id', $id)->where('author_role', '!=', self::TEAM)->exists();
    }

    private static function dropAnswers(int $id): void
    {
        foreach (QbQuestionComment::anyInstitution()->where('parent_id', $id)->where('author_role', self::TEAM)->get(['id', 'institution_id']) as $r) {
            Tenancy::as(Institution::findOrFail($r->institution_id), fn () => QbQuestionComment::whereKey($r->id)->delete());
        }
    }

    /** D27 erasure of a person: their comments and the reports they made */
    public static function forget(int $userId): void
    {
        QbQuestionCommentReport::where('user_id', $userId)->delete();
        foreach (QbQuestionComment::where('user_id', $userId)->orderByDesc('id')->get() as $c) self::remove($c);
    }

    /** one report a person; after REPORTS of them the comment is out of sight until it is looked at */
    public function report(User $user, int $id): void
    {
        $c = $this->shown()->whereNotNull('body')->findOrFail($id);
        $this->question($user, (int) $c->qb_question_id);
        if ((int) $c->user_id === $user->id) throw new BusinessException(__('errors.qb_comment_own'), 'qb_comment_own', 422);
        QbQuestionCommentReport::createOrFirst(['qb_question_comment_id' => $c->id, 'user_id' => $user->id]);
    }

    /** the comments to look at: reported since the last look, or hidden. Of the bound institution, or of all for the Super Admin */
    public function toReview(bool $all): array
    {
        $rows = ($all ? QbQuestionComment::anyInstitution() : QbQuestionComment::query())->whereNotNull('body')->select('qb_question_comments.*')->selectSub($this->reports(), 'reports')
            ->where(fn ($w) => $w->whereNotNull('hidden_at')->orWhereRaw('(' . $this->reports()->toRawSql() . ') > cleared_reports'))
            ->orderByRaw('hidden_at is not null')->orderByDesc('id')->limit(200)->get();
        $names = $all ? collect() : User::whereIn('id', $rows->where('author_role', '!=', self::TEAM)->pluck('user_id')->filter())->pluck('name', 'id');
        $places = $all ? Institution::whereIn('id', $rows->pluck('institution_id')->unique())->pluck('name', 'id') : collect();
        $questions = QbQuestion::whereIn('id', $rows->pluck('qb_question_id')->unique())->pluck('question_text', 'id');
        $classes = QbClassLevel::whereIn('id', $rows->pluck('qb_class_level_id')->filter()->unique())->get(['id', 'name_bn', 'name_en'])->keyBy('id');
        return $rows->map(fn ($c) => ['id' => $c->id, 'body' => $c->body, 'role' => $c->author_role, 'class' => $classes->get($c->qb_class_level_id)?->only(['name_bn', 'name_en']),
            'question' => $questions[$c->qb_question_id] ?? null, 'reports' => max(0, (int) $c->reports - $c->cleared_reports),
            'state' => $c->hidden_at ? 'hidden' : ((int) $c->reports - $c->cleared_reports >= self::REPORTS ? 'waiting' : 'shown'), 'created_at' => $c->created_at?->toIso8601String()]
            + ($all ? ['institution' => $places[$c->institution_id] ?? null] : ['name' => $names[$c->user_id] ?? null]))->values()->all();
    }

    /** hide, or show again; either way the reports so far are settled. Audited, without the text */
    public function decide(int $id, bool $hide, User $by, bool $all): void
    {
        $c = ($all ? QbQuestionComment::anyInstitution() : QbQuestionComment::query())->whereNotNull('body')->findOrFail($id);
        $write = function () use ($c, $hide, $by) {
            DB::transaction(function () use ($c, $hide, $by) {
                QbQuestionComment::findOrFail($c->id)->update(['hidden_at' => $hide ? now() : null, 'hidden_by' => $hide ? $by->id : null,
                    'cleared_reports' => QbQuestionCommentReport::anyInstitution()->where('qb_question_comment_id', $c->id)->count()]);
                AuditLog::record($hide ? 'qb_comment.hidden' : 'qb_comment.restored', $c, ['qb_question_id' => $c->qb_question_id]);
            });
        };
        $all ? Tenancy::as(Institution::findOrFail($c->institution_id), $write) : $write();
    }

    /** the comments that can be read: not hidden and not waiting for a look; the writer also gets their own hidden ones, marked so */
    private function shown(?User $for = null): Builder
    {
        return QbQuestionComment::anyInstitution()->where(fn ($w) => $w->where(fn ($q) => $q->whereNull('hidden_at')->whereRaw('(' . $this->reports()->toRawSql() . ') < cleared_reports + ' . self::REPORTS))
            ->when($for, fn ($q) => $q->orWhere('qb_question_comments.user_id', $for->id)));
    }

    private function reports(): Builder
    {
        return QbQuestionCommentReport::anyInstitution()->whereColumn('qb_question_comment_reports.qb_question_comment_id', 'qb_question_comments.id')->selectRaw('count(*)');
    }

    /** @return \Closure(QbQuestionComment): array the only shape in which a comment reaches a reader */
    private function about(User $user, $rows): \Closure
    {
        $i = Tenancy::current();
        $known = $i->id !== LearnerRegistrationService::institution()->id;                        // self-registered students are strangers to each other
        $near = $rows->filter(fn ($c) => $known && $c->author_role !== self::TEAM && (int) $c->institution_id === (int) $i->id);
        $names = User::whereIn('id', $near->pluck('user_id')->filter()->unique())->pluck('name', 'id');
        $classes = QbClassLevel::whereIn('id', $rows->pluck('qb_class_level_id')->filter()->unique())->get(['id', 'name_bn', 'name_en'])->keyBy('id');
        $mine = $rows->where('user_id', $user->id)->pluck('id');
        $seen = $mine->isEmpty() ? collect() : $this->shown()->whereIn('id', $mine)->pluck('id');
        $told = QbQuestionCommentReport::where('user_id', $user->id)->whereIn('qb_question_comment_id', $rows->pluck('id'))->pluck('qb_question_comment_id');
        return fn (QbQuestionComment $c) => $c->body === null ? ['id' => $c->id, 'removed' => true] : ['id' => $c->id, 'removed' => false, 'body' => $c->body, 'role' => $c->author_role,
            'class' => $classes->get($c->qb_class_level_id)?->only(['name_bn', 'name_en']), 'mine' => $mine->contains($c->id), 'hidden' => $mine->contains($c->id) && !$seen->contains($c->id),
            'reported' => $told->contains($c->id), 'created_at' => $c->created_at?->toIso8601String()]
            + ($known && (int) $c->institution_id === (int) $i->id && isset($names[$c->user_id]) ? ['name' => $names[$c->user_id]] : []);
    }

    /** the text as it is kept, or a refusal */
    private static function text(string $body): string
    {
        $body = self::clean($body);
        if ($body === '') throw \Illuminate\Validation\ValidationException::withMessages(['body' => __('validation.required', ['attribute' => 'body'])]);
        if (self::hasContact($body)) throw \Illuminate\Validation\ValidationException::withMessages(['body' => __('errors.qb_comment_contact')]);
        return $body;
    }

    private static function clean(string $body): string
    {
        $body = preg_replace('/[^\P{C}\n\x{200C}\x{200D}]/u', '', str_replace(["\r\n", "\r"], "\n", $body));
        return trim(preg_replace("/\n{3,}/", "\n\n", $body));
    }

    /** a phone number, an email address or a link, also with Bangla digits, spaces or dashes between the digits */
    public static function hasContact(string $body): bool
    {
        $s = strtr(preg_replace('/[\x{200B}-\x{200F}\x{2060}\x{FEFF}]/u', '', mb_strtolower($body)), array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9)));
        $s = mb_convert_kana($s, 'as');                                             // full-width letters and digits
        if (preg_match('/[^\s@]+\s*@\s*[a-z0-9-]+\s*\.\s*[a-z]{2,}/u', $s)) return true;
        if (preg_match('~https?:|www\.|\b[a-z][a-z0-9-]*\.[a-z]{2,}/[a-z@+]|\b(t|m|wa|fb)\.me\b|\bbit\.ly\b|\b[a-z0-9-]{2,}\.(com|net|org|info|xyz|edu|gov|app|site|online|shop|club|link|bd)\b~u', $s)) return true;
        $s = preg_replace('/(?<=\d)[\s\-.()_]+(?=\d)/u', '', $s);
        return (bool) preg_match('/(?<!\d)(\+?88)?01[3-9]\d{8}(?!\d)|\+\d{9,}/', $s);
    }
}
