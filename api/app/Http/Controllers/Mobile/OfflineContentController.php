<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Controllers\QuestionBank\QbStudentController;
use App\Http\Controllers\Syllabus\LessonPlanController;
use App\Http\Resources\{QbContentPublicResource, QbQuestionPublicResource};
use App\Models\{Batch, BatchTeacher, Homework, LearnerProfile, LessonPlan, Program, QbChapter, QbConcept, QbMedia, QbQuestion, QbResource, QbSubject, QbTopic, QbUnlock, Student, Subject,
    SyllabusUnit, Teacher, User};
use App\Services\{AcademicStructureService, ModuleGate};
use App\Services\Learner\StudentPackService;
use App\Services\Syllabus\SyllabusService;
use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache, Storage};
use Illuminate\Support\Str;

/**
 * D278 / D280 RM.16 (docs/modules/mobile-app.md section 17): what a teacher or a student may save on the phone, and its download.
 * The phone gets nothing the web would not open: the same catalogue scope (published only), the same unlocks (a teacher's
 * institution: qb_unlocks; a student's own: QbStudentController::owned - unlocks and packs), the same answer-hiding shapes
 * (QbQuestionPublicResource, QbContentPublicResource). Question-bank items only for the user's own class (D280 (4)).
 * A download link is a one-time token in the application cache for 5 minutes, bound to the user, the phone and the institution;
 * never in a table or a log (D280 (1), (2)). Nothing is bought, no row is written, no amount moves.
 * The institution's own items (D278, part 2): homework (a teacher's own; a student's by their active enrollments, as the web's
 * list), the syllabus unit tree per subject (a teacher's batch_teachers subjects; a student's completed chapters, only when
 * `syllabus.show_parents` is on) and lesson plans (a teacher's own). Their catalog answer carries the full permitted id list.
 * `class_material` is accepted but empty: the web has no class materials yet (docs/DECISIONS.md, RM.16 part 2).
 */
class OfflineContentController extends Controller
{
    public const QB_KINDS = ['qb_question' => 'question', 'qb_concept' => 'concept', 'qb_resource' => 'resource'];
    /** kind => the module that must be on (the web's `module:` gate for the same reads) */
    public const KINDS = ['qb_question' => 'question_bank', 'qb_concept' => 'question_bank', 'qb_resource' => 'question_bank',
        'class_material' => 'online_class', 'homework' => 'homework', 'syllabus' => 'syllabus', 'lesson_plan' => 'syllabus'];
    public const ROLES = ['teacher', 'student'];
    public const PAGE = 100;
    public const MAX_IDS = 500;
    public const LINK_SECONDS = 300;
    public const OFFLINE_DAYS = 30;          // section 17: a purchased item opens 30 days after the last successful sync

    public function __construct(private ModuleGate $gate, private AcademicStructureService $academic, private SyllabusService $syllabus) {}

    /** GET /offline/catalog?kind=&qb_subject_id=&qb_chapter_id=&qb_topic_id=&cursor= | ?kind=&ids= */
    public function catalog(Request $request)
    {
        $f = $request->validate(['kind' => 'required|string|in:' . implode(',', array_keys(self::KINDS)),
            'qb_subject_id' => 'nullable|integer', 'qb_chapter_id' => 'nullable|integer', 'qb_topic_id' => 'nullable|integer',
            'cursor' => ['nullable', 'string', 'regex:/\A[0-9]{1,18}\z/'], 'ids' => ['nullable', 'string', 'max:10000', 'regex:/\A[0-9]{1,18}(,[0-9]{1,18})*\z/']]);
        $user = $request->user();
        $kind = $f['kind'];
        $allowed = $this->may($user, $kind) && $this->gate->allows(Tenancy::current(), self::KINDS[$kind]);   // parents, staff: an empty list
        $query = $allowed ? $this->scoped($user, $kind) : null;
        $qb = isset(self::QB_KINDS[$kind]);

        if (isset($f['ids'])) {                          // D280 (4): which of the phone's saved ids are still permitted
            $ids = array_values(array_unique(array_map('intval', explode(',', $f['ids']))));
            if (count($ids) > self::MAX_IDS) return $this->noStore(response()->json(['success' => false, 'error' => 'validation_failed',
                'message' => __('errors.validation_failed'), 'errors' => ['ids' => ['at most ' . self::MAX_IDS]]], 422));
            $permitted = $query ? $query->whereIn('id', $ids)->orderBy('id')->pluck('id')->map(fn ($v) => (int) $v)->all() : [];
            return $this->noStore(response()->json(['success' => true, 'data' => ['kind' => $kind, 'permitted_ids' => $permitted]]));
        }

        $all = !$qb && $query ? (clone $query)->orderBy('id')->pluck('id')->map(fn ($v) => (int) $v)->all() : [];
        $rows = $query ? ($qb ? $this->narrow($query, $kind, $f) : $query)->when($f['cursor'] ?? null, fn ($q, $c) => $q->where('id', '>', (int) $c))
            ->orderBy('id')->limit(self::PAGE + 1)->get() : collect();
        $more = $rows->count() > self::PAGE;
        $rows = $rows->take(self::PAGE)->values();
        $open = $rows->isEmpty() ? [] : $this->opened($user, $kind, $rows->pluck('id')->map(fn ($v) => (int) $v)->all());
        return $this->noStore(response()->json(['success' => true, 'data' => [
            'kind' => $kind,
            'items' => $rows->map(fn ($r) => $this->entry($kind, $r, in_array((int) $r->id, $open, true), $user))->all(),
            'next_cursor' => $more ? (string) $rows->last()->id : null,
        ] + ($qb ? [] : ['permitted_ids' => $all])]));   // D278: the institution's own kinds - the full permitted list every time
    }

    /** POST /offline/items/{kind}/{id}/link: {url, expires_at} - a one-time token, 5 minutes, this user and this phone */
    public function link(Request $request, string $kind, int $id)
    {
        $user = $request->user();
        if ($refusal = $this->refusal($user, $kind)) return $refusal;
        $model = self::model($kind);
        if (!$model || !$model::whereKey($id)->exists()) return $this->noStore(response()->json(['success' => false, 'error' => 'not_found', 'message' => __('errors.not_found')], 404));
        if (!$this->scoped($user, $kind)?->whereKey($id)->exists()) return $this->forbidden();

        $token = Str::random(64);
        $expires = now()->addSeconds(self::LINK_SECONDS);
        Cache::put(self::key($token), ['user_id' => $user->id, 'device_id' => app('mobile.device')->id, 'institution_id' => Tenancy::current()->id,
            'kind' => $kind, 'id' => $id], $expires);
        return $this->noStore(response()->json(['success' => true, 'data' => [
            'url' => $request->getSchemeAndHttpHost() . '/api/mobile/v1/offline/download/' . $token,
            'expires_at' => $expires->toIso8601String(),
        ]]));
    }

    /** GET /offline/download/{token}: the first use spends it; the rights are checked again */
    public function download(Request $request, string $token)
    {
        $grant = preg_match('/\A[A-Za-z0-9]{40,128}\z/', $token) ? Cache::pull(self::key($token)) : null;
        if (!is_array($grant)) return $this->noStore(response()->json(['success' => false, 'error' => 'link_expired', 'message' => __('errors.link_expired')], 410));
        $user = $request->user();
        if ((int) $grant['user_id'] !== (int) $user->id || (int) $grant['device_id'] !== (int) app('mobile.device')->id
            || (int) $grant['institution_id'] !== (int) Tenancy::current()->id) return $this->forbidden();   // spent all the same
        $kind = (string) $grant['kind'];
        if ($refusal = $this->refusal($user, $kind)) return $refusal;
        $item = $this->scoped($user, $kind)?->whereKey((int) $grant['id'])->first();
        if (!$item) return $this->forbidden();
        $open = $this->opened($user, $kind, [(int) $item->id]) !== [];

        if ($kind === 'qb_resource' && $open && $item->file) {                     // the file itself
            $headers = ['Content-Type' => $item->file->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff'];
            return Storage::disk('private')->download($item->file->path, 'resource-' . $item->id . '.' . pathinfo($item->file->path, PATHINFO_EXTENSION), $headers);
        }
        $data = match ($kind) {
            'qb_question' => self::embed(QbQuestionPublicResource::make($item, $open)),
            'qb_concept'  => self::embed(QbContentPublicResource::concept($item, $open)),
            'qb_resource' => self::embed(QbContentPublicResource::resource($item, false)),   // not unlocked: title, page count and the preview pages
            default       => $this->package($user, $kind, $item, withFile: true),
        };
        return $this->noStore(response()->json(['success' => true, 'data' => ['kind' => $kind, 'id' => (int) $item->id, 'purchased' => $open,
            'content_hash' => $this->hash($kind, $item, $open, $user), 'item' => $data]]));
    }

    /** null when this user may use this kind now; otherwise the refusal */
    private function refusal(User $user, string $kind)
    {
        if (!$this->may($user, $kind)) return $this->forbidden();
        if (!$this->gate->allows(Tenancy::current(), self::KINDS[$kind])) return $this->noStore(response()->json(['success' => false, 'error' => 'module_disabled',
            'message' => __('errors.module_disabled'), 'module' => self::KINDS[$kind]], 403));
        return null;
    }

    /** section 17: teachers and students; a lesson plan is the teacher's only */
    private function may(User $user, string $kind): bool
    {
        return isset(self::KINDS[$kind]) && in_array($user->role, self::ROLES, true) && !($kind === 'lesson_plan' && $user->role !== 'teacher');
    }

    /** what this user may save of this kind; null = nothing */
    private function scoped(User $user, string $kind): ?Builder
    {
        return isset(self::QB_KINDS[$kind]) ? $this->qbScope($user, $kind) : $this->institutionScope($user, $kind);
    }

    /** D278 part 2: the institution's own items, by the web's own reads */
    private function institutionScope(User $user, string $kind): ?Builder
    {
        $teacher = $user->role === 'teacher' ? Teacher::where('user_id', $user->id)->first() : null;
        $student = $user->role === 'student' ? Student::where('user_id', $user->id)->first() : null;
        if (!$teacher && !$student) return null;
        if ($kind === 'lesson_plan') return $teacher ? LessonPlan::where('teacher_id', $teacher->id) : null;   // LessonPlanController::index
        if ($kind === 'homework') {
            if ($teacher) return Homework::where('teacher_id', $teacher->id);                                     // HomeworkController::index
            $e = $student->activeEnrollments()->get(['program_id', 'batch_id']);                                  // HomeworkController::mine
            if ($e->isEmpty()) return null;
            return Homework::where(function ($q) use ($e) {
                foreach ($e as $en) $q->orWhere(fn ($w) => $w->where('program_id', $en->program_id)->where(fn ($b) => $b->whereNull('batch_id')->orWhere('batch_id', $en->batch_id)));
            });
        }
        if ($kind !== 'syllabus') return null;                                                                  // class_material: not on the web yet
        $ids = [];
        if ($teacher) {                                                                                          // SyllabusService::mayTeach: batch_teachers, subject 0 = every subject
            foreach (BatchTeacher::with('batch:id,program_id')->where('teacher_id', $teacher->id)->get() as $bt) {
                if (!$bt->batch) continue;
                $ids = [...$ids, ...Subject::where('program_id', $bt->batch->program_id)->when((int) $bt->subject_id !== 0, fn ($q) => $q->whereKey($bt->subject_id))->pluck('id')->all()];
            }
        } else {                                                                                                 // SyllabusReportController::mine
            if (!$this->syllabus->showParents()) return null;
            $batch = $student->batch ?? Batch::find($student->batch_id);
            $ids = $batch ? Subject::where('program_id', $batch->program_id)->pluck('id')->all() : [];
        }
        $withUnits = $ids ? SyllabusUnit::whereIn('subject_id', $ids)->distinct()->pluck('subject_id')->map(fn ($v) => (int) $v)->all() : [];
        return Subject::whereIn('id', $withUnits);
    }

    /** D280 (4): the published items of this kind at the user's own class(es); none without a class link */
    private function qbScope(User $user, string $kind): Builder
    {
        $classes = $this->classesOf($user);
        $query = (self::model($kind))::query();
        if (!$classes) return $query->whereIn('id', []);
        if ($kind === 'qb_question') {
            if ($user->role === 'student') $query = app(StudentPackService::class)->visible($user, $query);   // D382: as the web's list
            return $query->whereHas('classLevels', fn ($c) => $c->whereIn('qb_class_levels.id', $classes));
        }
        $chapters = QbChapter::whereHas('classLevels', fn ($c) => $c->whereIn('qb_class_levels.id', $classes))->pluck('id')->all();
        $topics = $chapters ? QbTopic::whereIn('qb_chapter_id', $chapters)->pluck('id')->all() : [];
        if ($kind === 'qb_concept') return $query->whereIn('qb_topic_id', $topics ?: [0]);
        $subjects = QbSubject::whereHas('classLevels', fn ($c) => $c->whereIn('qb_class_levels.id', $classes))->pluck('id')->all();
        return $query->where(fn ($q) => $q->whereIn('qb_chapter_id', $chapters ?: [0])->orWhereIn('qb_topic_id', $topics ?: [0])
            ->orWhere(fn ($s) => $s->whereNull('qb_chapter_id')->whereNull('qb_topic_id')->whereIn('qb_subject_id', $subjects ?: [0])));
    }

    /** the phone's subject / chapter / topic choice, as the web's lists */
    private function narrow(Builder $query, string $kind, array $f): Builder
    {
        if ($kind !== 'qb_concept') {
            foreach (['qb_subject_id', 'qb_chapter_id', 'qb_topic_id'] as $col) $query->when($f[$col] ?? null, fn ($q, $v) => $q->where($col, $v));
            return $query;
        }
        if ($f['qb_topic_id'] ?? null) $query->where('qb_topic_id', $f['qb_topic_id']);
        if ($f['qb_chapter_id'] ?? null) $query->whereIn('qb_topic_id', QbTopic::where('qb_chapter_id', $f['qb_chapter_id'])->pluck('id')->all() ?: [0]);
        if ($f['qb_subject_id'] ?? null) $query->whereIn('qb_topic_id',
            QbTopic::whereIn('qb_chapter_id', QbChapter::where('qb_subject_id', $f['qb_subject_id'])->pluck('id')->all() ?: [0])->pluck('id')->all() ?: [0]);
        return $query;
    }

    /** a student's own class (LearnerProfile, else the program's); a teacher's: the classes of their own batches' programs */
    private function classesOf(User $user): array
    {
        if ($user->role === 'student') {
            if ($own = LearnerProfile::where('user_id', $user->id)->value('qb_class_level_id')) return [(int) $own];
            $programId = Student::where('user_id', $user->id)->value('program_id');
            $class = $programId ? Program::whereKey($programId)->value('qb_class_level_id') : null;
            return $class ? [(int) $class] : [];
        }
        $teacher = Teacher::where('user_id', $user->id)->first();
        if (!$teacher) return [];
        $programs = $this->academic->batchesOf($teacher)->pluck('program_id')->unique()->values()->all();
        return $programs ? Program::whereIn('id', $programs)->whereNotNull('qb_class_level_id')->pluck('qb_class_level_id')->map(fn ($v) => (int) $v)->unique()->values()->all() : [];
    }

    /** the ids the web would open for this user: a teacher by the institution's unlocks, a student by their own */
    private function opened(User $user, string $kind, array $ids): array
    {
        if (!isset(self::QB_KINDS[$kind])) return [];                     // the institution's own items are never sold
        $type = self::QB_KINDS[$kind];
        if ($user->role === 'student') return app(QbStudentController::class)->owned($user, $type, $ids);
        return QbUnlock::where('item_type', $type)->whereIn('item_id', $ids)->pluck('item_id')->map(fn ($v) => (int) $v)->all();
    }

    private function entry(string $kind, $row, bool $open, User $user): array
    {
        $title = match ($kind) {
            'qb_question' => Str::limit(trim(strip_tags((string) $row->question_text)), 120),
            'homework'    => $row->title,
            'syllabus'    => $row->name,
            'lesson_plan' => trim($row->planned_date->format('Y-m-d') . ' ' . Str::limit((string) $row->objective, 100)),
            default       => $row->title_bn,
        };
        $size = null;                                    // text items: known only once packed
        if ($kind === 'qb_resource') $size = $open ? (int) ($row->file?->size_bytes ?? 0) : (int) $row->previews()->sum('size_bytes');
        if ($kind === 'homework' && $row->file_path && Storage::disk('private')->exists($row->file_path)) $size = (int) Storage::disk('private')->size($row->file_path);
        return ['kind' => $kind, 'id' => (int) $row->id, 'title' => $title, 'size' => $size, 'content_hash' => $this->hash($kind, $row, $open, $user),
            'purchased' => $open, 'offline_until' => $open ? now()->addDays(self::OFFLINE_DAYS)->toIso8601String() : null];
    }

    /** changes when the item is edited or when it opens / closes for this user, so the phone fetches it again */
    private function hash(string $kind, $row, bool $open, User $user): string
    {
        if (!isset(self::QB_KINDS[$kind])) return substr(hash('sha256', $kind . '|' . json_encode($this->package($user, $kind, $row, withFile: false), JSON_UNESCAPED_UNICODE)), 0, 32);
        return substr(hash('sha256', implode('|', [$kind, $row->id, optional($row->updated_at)->toIso8601String(), $open ? 1 : 0,
            $kind === 'qb_resource' ? (int) $row->qb_media_id : 0])), 0, 32);
    }

    /** D280 (3): the institution's own items as the web shows them; a homework file inside the package (the web's 5 MB limit) */
    private function package(User $user, string $kind, $item, bool $withFile): array
    {
        if ($kind === 'lesson_plan') return LessonPlanController::row($item) + ['subject' => Subject::whereKey($item->subject_id)->value('name')];
        if ($kind === 'syllabus') {
            if ($user->role === 'student') {                                // the web's completed chapters (SyllabusService::completedFor), one subject
                $s = Student::where('user_id', $user->id)->first();
                $batch = $s ? ($s->batch ?? Batch::find($s->batch_id)) : null;
                $tree = $batch ? $this->syllabus->coverage($batch, (int) $item->id)['tree'] : [];
                return ['subject' => $item->name, 'chapters' => collect($tree)->filter(fn ($n) => $n['covered'])->pluck('title')->values()->all(), 'total_chapters' => count($tree)];
            }
            return ['subject' => ['id' => (int) $item->id, 'name' => $item->name], 'program_id' => (int) $item->program_id,
                'units' => $this->syllabus->units((int) $item->program_id, (int) $item->id)->map(fn ($u) => $u->only(['id', 'parent_id', 'title', 'term', 'planned_periods', 'sort_order']))->values()->all()];
        }
        $item->loadMissing(['subject:id,name', 'program:id,name', 'batch:id,name']);
        $out = ['id' => (int) $item->id, 'title' => $item->title, 'description' => $item->description, 'due_date' => $item->due_date?->toDateString(),
            'subject' => $item->subject?->only(['id', 'name']), 'program' => $item->program?->only(['id', 'name']), 'batch' => \App\Support\SectionName::of($item->batch),
            'created_at' => $item->created_at?->toIso8601String(), 'has_file' => (bool) $item->file_path];
        $disk = Storage::disk('private');
        if ($item->file_path && $disk->exists($item->file_path)) {
            $out['file'] = $withFile
                ? ['mime' => $disk->mimeType($item->file_path), 'name' => 'homework-' . $item->id . '.' . pathinfo($item->file_path, PATHINFO_EXTENSION), 'data' => base64_encode($disk->get($item->file_path))]
                : ['size' => $disk->size($item->file_path), 'path_hash' => hash('sha256', $item->file_path)];
        }
        return $out;
    }

    /** D280 (3): pictures travel inside the package, never as a storage link */
    private static function embed(array $data): array
    {
        $swap = function (array $list): array {
            $media = QbMedia::whereIn('id', array_column($list, 'id'))->get()->keyBy('id');
            return array_values(array_filter(array_map(function ($m) use ($media) {
                $row = $media->get($m['id']);
                if (!$row || !Storage::disk('private')->exists($row->path)) return null;
                return ['id' => (int) $row->id, 'mime' => $row->mime, 'data' => base64_encode(Storage::disk('private')->get($row->path))];
            }, $list)));
        };
        foreach (['media', 'previews'] as $k) if (isset($data[$k]) && is_array($data[$k])) $data[$k] = $swap($data[$k]);
        unset($data['file']);
        return $data;
    }

    private static function model(string $kind): ?string
    {
        return ['qb_question' => QbQuestion::class, 'qb_concept' => QbConcept::class, 'qb_resource' => QbResource::class,
            'homework' => Homework::class, 'syllabus' => Subject::class, 'lesson_plan' => LessonPlan::class][$kind] ?? null;
    }

    private static function key(string $token): string
    {
        return 'mobile_offline_link:' . hash('sha256', $token);
    }

    private function forbidden()
    {
        return $this->noStore(response()->json(['success' => false, 'error' => 'forbidden', 'message' => __('errors.forbidden')], 403));
    }

    private function noStore($response)
    {
        $response->headers->set('Cache-Control', 'no-store, private');
        return $response;
    }
}
