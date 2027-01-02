<?php

namespace App\Services\Mobile;

use App\Models\{Attendance, DepartmentMembership, Batch, BatchTeacher, Enrollment, Exam, ExamSubject, Expense, FeeCategory, FeeStructure, Notice, ParentStudent, Program, Result, Student, Subject, Teacher, User};
use App\Services\{CashBookService, DepartmentDutyPermissionService};
use App\Services\FeeService;
use App\Services\AcademicStructureService;
use App\Services\Fees\DueBlockService;
use App\Services\ModuleGate;
use App\Services\Notices\NoticeAudience;
use App\Support\Tenancy;
use App\Support\StudentFiles;
use Illuminate\Database\Eloquent\Builder;

/**
 * D273 / D276 RM.2 (mobile-app.md section 4): what each role's phone holds. Every query runs under the tenant scope (D25)
 * and narrows to the same rows the web shows this role:
 * - admin: the institution's programs, batches, subjects, students and active enrollments
 * - accountant: programs and batches (the web's GET /batches, /programs); students come with the fee data in a later RM.2 part
 * - teacher: own batches (AcademicStructureService::batchesOf), their programs and subjects, the students actively enrolled
 *   there, those enrollments and the last `mobile.sync.attendance_days` of those batches' attendance
 * - parent: own children (parent_student) and their active enrollments, batches, programs, subjects and recent attendance
 * - student: the same for the student's own record
 * - institution_staff: nothing yet - department limits (D90) are mapped to the phone in a later part (DECISIONS 2026-12-11)
 * Exams (module `exams`) and notices (module `notices`) only when the institution has the module, as the web's `module:` gate:
 * - exams: admin all; teacher the exams of own batches that have a subject they mark (subject teacher, or batch_teachers for
 *   that batch and subject - ExamService::batchesFor) and the marks of their own students in those subjects; parent and
 *   student only PUBLISHED exams and never a child whose result is held back by dues (DueBlockService, ResultController)
 * - notices: NoticeAudience::visible(), the web's own rule (admin all; others their target and places, published only)
 * Money (RM.2 part 3): admin and accountant get fee heads and structures (module `fees`), today's cash day (module `cashbook`)
 * and the expense heads in use (module `expenses`); the accountant also the student list and enrollments (mobile-app.md
 * section 4). A parent / student gets the child's own open dues (FeeService::dueLines, as /parent/fees and /student/fees).
 * The admin's and accountant's dues per student are not on the phone (owner, 2026-12-11: looked up when a student is opened).
 * institution_staff (D90 / D101 / D169): each entity only with the exact key its web read needs - programs `staff.program.index`,
 * batches `staff.batch.index`, subjects `staff.subject.index`, students `staff.student.index`, enrollments
 * `staff.enrollment.for_student`, cash day `staff.cash_book.show`, expense heads `staff.expense.index` - held in any active
 * department (DepartmentDutyPermissionService::keys: department mode on, membership and duty valid today). Fee heads, structures
 * and notices stay closed to staff, as on the web. No department mode or no key: nothing.
 * A COMPUTED entity has no table: [computed(): rows] - every row carries a string or int `id`, and the change feed compares a
 * hash of all its rows (mobile-app.md section 4 "content-hash"), sending every row again when anything changed.
 *
 * An entity is [table, query(): Builder, row(Model): array, key: ?callable(Builder): array]. `key` adds fields to the
 * membership fingerprint when a row's visible content lives in a table without updated_at (a student's name is on users).
 */
class SyncScope
{
    public function __construct(private AcademicStructureService $academic, private ModuleGate $gate, private NoticeAudience $notices,
        private DueBlockService $dueBlock) {}

    /** @return string[] entity names, in snapshot order (parents before children) */
    public function entityNames(User $user): array
    {
        return array_keys($this->entities($user));
    }

    /** @return array<string, array{table: string, query: callable, row: callable, key: ?callable}> */
    public function entities(User $user): array
    {
        $set = match ($user->role) {
            'admin'      => $this->academicSet(null, null, attendance: false) + $this->examSet(null, null, null) + $this->moneySet(),
            'accountant' => array_intersect_key($this->academicSet(null, null, attendance: false), array_flip(['programs', 'batches', 'students', 'enrollments']))
                + $this->moneySet(),
            'teacher'    => $this->forTeacher($user),
            'parent'     => $this->forStudents(ParentStudent::where('parent_user_id', $user->id)->pluck('student_id')->all()),
            'student'    => $this->forStudents(Student::where('user_id', $user->id)->pluck('id')->all()),
            'institution_staff' => $this->forStaff($user),
            default      => [],
        };
        if (in_array($user->role, ['admin', 'teacher', 'accountant', 'parent', 'student'], true) && $this->on('notices')) {   // the web's notice route roles
            $set['notices'] = ['table' => 'notices', 'key' => null, 'query' => fn () => $this->notices->visible($user),
                'row'   => fn (Notice $n) => ['id' => $n->id, 'title' => $n->title, 'content' => $n->content, 'target' => $n->target,
                    'program_id' => $n->program_id, 'batch_id' => $n->batch_id, 'memo_no' => $n->memo_no,
                    'published_at' => $n->published_at?->toIso8601String(), 'require_ack' => (bool) $n->require_ack,
                    'ack_deadline' => $n->ack_deadline?->toDateString()]];
        }
        return $set;
    }

    private function forTeacher(User $user): array
    {
        $teacher = Teacher::where('user_id', $user->id)->first();
        $batchIds = $teacher ? $this->academic->batchesOf($teacher)->pluck('id')->all() : [];
        return $this->academicSet($batchIds, null, attendance: true) + ($teacher ? $this->examSet($teacher, $batchIds, null) : []);
    }

    private function forStudents(array $studentIds): array
    {
        $batchIds = Enrollment::whereIn('student_id', $studentIds)->where('status', 'active')->pluck('batch_id')->unique()->values()->all();
        return $this->academicSet($batchIds, $studentIds, attendance: true) + $this->examSet(null, null, $studentIds) + $this->duesSet($studentIds);
    }

    /** the web read's exact key for each entity a staff member may get */
    private const STAFF_KEYS = [
        'programs' => 'staff.program.index', 'batches' => 'staff.batch.index', 'subjects' => 'staff.subject.index',
        'students' => 'staff.student.index', 'enrollments' => 'staff.enrollment.for_student',
        'cash_day' => 'staff.cash_book.show', 'expense_heads' => 'staff.expense.index',
    ];

    private function forStaff(User $user): array
    {
        $keys = self::staffKeys($user);
        $allowed = array_keys(array_filter(self::STAFF_KEYS, fn ($key) => in_array($key, $keys, true)));
        if (!$allowed) return [];
        $set = $this->academicSet(null, null, attendance: false) + array_diff_key($this->moneySet(), array_flip(['fee_categories', 'fee_structures']));
        return array_intersect_key($set, array_flip($allowed));
    }

    /** every duty key the staff member holds today, over all active departments (the web selects one per request; the phone carries the union) */
    public static function staffKeys(User $user): array
    {
        $today = today()->toDateString();
        $departments = DepartmentMembership::where('user_id', $user->id)->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $today))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $today))->pluck('department_id')->unique();
        $service = app(DepartmentDutyPermissionService::class);
        return $departments->flatMap(fn ($id) => $service->keys($user, (int) $id))->unique()->values()->all();
    }

    /** fee heads and structures, today's cash day, expense heads - admin and accountant */
    private function moneySet(): array
    {
        $set = [];
        if ($this->on('fees')) {
            $set['fee_categories'] = ['table' => 'fee_categories', 'key' => null, 'query' => fn () => FeeCategory::query(),
                'row'   => fn (FeeCategory $c) => $c->only(['id', 'name', 'amount', 'frequency', 'applicable_to', 'completes_admission'])];
            $set['fee_structures'] = ['table' => 'fee_structures', 'key' => null, 'query' => fn () => FeeStructure::query(),
                'row'   => fn (FeeStructure $s) => $s->only(['id', 'program_id', 'batch_id', 'fee_category_id', 'amount', 'academic_year_id'])];
        }
        if ($this->on('cashbook')) {
            $set['cash_day'] = ['computed' => function () {
                $d = app(CashBookService::class)->show(now()->toDateString());
                return [['id' => $d['date'], 'date' => $d['date'], 'status' => $d['status'], 'opening_cash' => $d['opening_cash'],
                    'cash_in' => $d['cash_in'], 'cash_out' => $d['cash_out'], 'expected_closing' => $d['expected_closing']]];
            }];
        }
        if ($this->on('expenses')) {
            $set['expense_heads'] = ['computed' => fn () => Expense::query()->distinct()->orderBy('category')->pluck('category')
                ->map(fn ($c) => ['id' => $c, 'name' => $c])->all()];
        }
        return $set;
    }

    /** a parent's children's / the student's own open dues, exactly the web portal's lines */
    private function duesSet(array $studentIds): array
    {
        if (!$this->on('fees') || !$studentIds) return [];
        return ['dues' => ['computed' => fn () => Student::whereIn('id', $studentIds)->orderBy('id')->get()
            ->flatMap(fn (Student $s) => app(FeeService::class)->dueLines($s)->map(fn ($l) => ['id' => $l['key'], 'student_id' => $s->id] + $l))
            ->values()->all()]];
    }

    private function on(string $module): bool
    {
        return $this->gate->allows(Tenancy::current(), $module);
    }

    /**
     * exams, exam_subjects, results - [] when the module is off.
     * $teacher set: a teacher's own batches ($batchIds); $studentIds set: a parent's children or the student; neither: admin.
     */
    private function examSet(?Teacher $teacher, ?array $batchIds, ?array $studentIds): array
    {
        if (!$this->on('exams')) return [];
        $subjectIds = []; $examQuery = null;   // set for a teacher only
        if ($studentIds !== null) {
            // published only, and dues hold a child's results back exactly as the web portal does (D197 AAD.1); re-checked on every sync
            $shown = fn () => array_values(array_filter($studentIds, fn ($id) => ($s = Student::find($id)) && !$this->dueBlock->isBlocked($s, 'result')));
            $results = fn () => Result::query()->whereIn('student_id', $shown())->whereIn('exam_id', Exam::query()->where('status', 'published')->select('id'));
        } elseif ($teacher) {
            $own = Subject::where('teacher_id', $teacher->id)->pluck('id')->all();   // subject teacher: every batch of the exam
            $pairs = BatchTeacher::where('teacher_id', $teacher->id)->whereIn('batch_id', $batchIds)->get(['batch_id', 'subject_id']);
            $enrolled = fn (array $batches) => Enrollment::query()->where('status', 'active')->whereIn('batch_id', $batches)->select('student_id');
            $results = fn () => Result::query()->where(function (Builder $w) use ($own, $pairs, $batchIds, $enrolled) {
                $w->where(fn ($q) => $q->whereIn('subject_id', $own ?: [0])->whereIn('student_id', $enrolled($batchIds)));
                foreach ($pairs as $p) $w->orWhere(fn ($q) => $q->where('subject_id', $p->subject_id)->whereIn('student_id', $enrolled([$p->batch_id])));
            });
            $subjectIds = array_values(array_unique(array_merge($own, $pairs->pluck('subject_id')->map(fn ($v) => (int) $v)->all())));
            $programIds = Batch::whereIn('id', $batchIds)->pluck('program_id')->unique()->values()->all();
            $examQuery = fn () => Exam::query()->whereIn('program_id', $programIds)
                ->where(fn ($q) => $q->whereNull('batch_id')->orWhereIn('batch_id', $batchIds))
                ->whereIn('id', ExamSubject::query()->whereIn('subject_id', $subjectIds ?: [0])->select('exam_id'));
        } else {
            $results = fn () => Result::query();
        }
        $exams = $examQuery ?? ($studentIds !== null
            ? fn () => Exam::query()->where('status', 'published')->whereIn('id', $results()->select('exam_id'))
            : fn () => Exam::query());
        $examSubjects = fn () => ExamSubject::query()->whereIn('exam_id', $exams()->select('exams.id'))
            ->when($teacher, fn ($q) => $q->whereIn('subject_id', $subjectIds ?: [0]));

        return [
            'exams' => ['table' => 'exams', 'key' => null, 'query' => $exams,
                'row'   => fn (Exam $e) => ['id' => $e->id, 'name' => $e->name, 'program_id' => $e->program_id, 'batch_id' => $e->batch_id,
                    'exam_type' => $e->exam_type, 'academic_year' => (int) $e->academic_year, 'start_date' => $e->start_date?->toDateString(),
                    'end_date' => $e->end_date?->toDateString(), 'status' => $e->status]],
            'exam_subjects' => ['table' => 'exam_subjects', 'key' => null, 'query' => $examSubjects,
                'row'   => fn (ExamSubject $s) => ['id' => $s->id, 'exam_id' => $s->exam_id, 'subject_id' => $s->subject_id,
                    'full_marks' => $s->full_marks, 'pass_marks' => $s->pass_marks, 'exam_date' => $s->exam_date?->toDateString(),
                    'start_time' => $s->start_time, 'end_time' => $s->end_time, 'room' => $s->room, 'components' => $s->components,
                    'sort_order' => $s->sort_order]],
            'results' => ['table' => 'results', 'key' => null, 'query' => $results,
                'row'   => fn (Result $r) => ['id' => $r->id, 'exam_id' => $r->exam_id, 'student_id' => $r->student_id, 'subject_id' => $r->subject_id,
                    'marks_obtained' => $r->marks_obtained, 'component_marks' => $r->component_marks, 'percentage' => $r->percentage,
                    'grade' => $r->grade, 'grade_point' => $r->grade_point, 'is_absent' => (bool) $r->is_absent, 'is_pass' => $r->is_pass,
                    'teacher_remarks' => $r->teacher_remarks]],
        ];
    }

    /**
     * @param int[]|null $batchIds   null = the whole institution
     * @param int[]|null $studentIds null = every student of those batches
     */
    private function academicSet(?array $batchIds, ?array $studentIds, bool $attendance): array
    {
        $batches = fn () => Batch::query()->when($batchIds !== null, fn ($q) => $q->whereIn('batches.id', $batchIds));
        $programIds = fn () => $batches()->select('program_id');
        $students = fn () => Student::query()->with('user:id,name,name_alt')
            ->when($studentIds !== null, fn ($q) => $q->whereIn('students.id', $studentIds))
            ->when($studentIds === null && $batchIds !== null, fn ($q) => $q->whereHas('enrollments',
                fn ($e) => $e->where('status', 'active')->whereIn('batch_id', $batchIds)));
        $enrollments = fn () => Enrollment::query()->where('status', 'active')
            ->when($batchIds !== null, fn ($q) => $q->whereIn('batch_id', $batchIds))
            ->when($studentIds !== null, fn ($q) => $q->whereIn('student_id', $studentIds));

        $set = [
            'programs' => ['table' => 'programs', 'key' => null,
                'query' => fn () => Program::query()->when($batchIds !== null, fn ($q) => $q->whereIn('programs.id', $programIds())),
                'row'   => fn (Program $p) => $p->only(['id', 'name', 'numeric_name', 'code', 'group_name', 'is_active', 'sort_order'])],
            'batches' => ['table' => 'batches', 'key' => null, 'query' => $batches,
                'row'   => fn (Batch $b) => $b->only(['id', 'program_id', 'name', 'teacher_id', 'academic_year_id', 'schedule', 'room', 'status'])],
            'subjects' => ['table' => 'subjects', 'key' => null,
                'query' => fn () => Subject::query()->when($batchIds !== null, fn ($q) => $q->whereIn('subjects.program_id', $programIds())),
                'row'   => fn (Subject $s) => $s->only(['id', 'program_id', 'teacher_id', 'name', 'code', 'full_marks', 'pass_marks', 'is_optional'])],
            'students' => ['table' => 'students', 'query' => $students,
                'row'   => fn (Student $s) => ['id' => $s->id, 'student_id' => $s->student_id, 'name' => $s->user?->name, 'name_alt' => $s->user?->name_alt,
                    'roll_no' => $s->roll_no, 'program_id' => $s->program_id, 'batch_id' => $s->batch_id, 'gender' => $s->gender,
                    'status' => $s->status, 'photo_url' => StudentFiles::photoUrl($s)],
                // the name lives on users, which has no updated_at: a renamed student changes the fingerprint and the list is sent again
                'key'   => fn (Builder $q) => $q->leftJoin('users', 'users.id', '=', 'students.user_id')
                    ->orderBy('students.id')->get(['students.id', 'users.name', 'users.name_alt'])
                    ->map(fn ($r) => $r->id . '|' . $r->name . '|' . $r->name_alt)->all()],
            'enrollments' => ['table' => 'enrollments', 'key' => null, 'clock' => 'app', 'query' => $enrollments,   // Eloquent stamps it, in APP_TIMEZONE
                'row'   => fn (Enrollment $e) => $e->only(['id', 'student_id', 'program_id', 'batch_id', 'roll_no', 'is_primary', 'status'])],
        ];
        if ($attendance) {
            $from = now()->subDays((int) config('mobile.sync.attendance_days'))->toDateString();
            $set['attendances'] = ['table' => 'attendances', 'key' => null,
                'query' => fn () => Attendance::query()->where('date', '>=', $from)
                    ->when($batchIds !== null, fn ($q) => $q->whereIn('batch_id', $batchIds))
                    ->when($studentIds !== null, fn ($q) => $q->whereIn('student_id', $studentIds)),
                'row'   => fn (Attendance $a) => ['id' => $a->id, 'student_id' => $a->student_id, 'batch_id' => $a->batch_id,
                    'date' => substr((string) $a->getRawOriginal('date'), 0, 10), 'status' => $a->status]];
        }
        return $set;
    }

    /** The membership fingerprint: ids (plus `key` fields), sorted; compared through a hash in the cursor */
    public function fingerprint(array $entity): string
    {
        if (isset($entity['computed'])) return substr(hash('sha256', json_encode(($entity['computed'])())), 0, 32);   // content hash
        $q = ($entity['query'])();
        $keys = $entity['key'] ? ($entity['key'])($q) : $q->orderBy($entity['table'] . '.id')->pluck($entity['table'] . '.id')->all();
        return substr(hash('sha256', implode(',', $keys)), 0, 32);
    }

    /** @return int[] the ids the phone may keep; anything else is removed from the phone */
    public function ids(array $entity): array
    {
        if (isset($entity['computed'])) return array_column(($entity['computed'])(), 'id');
        return ($entity['query'])()->orderBy($entity['table'] . '.id')->pluck($entity['table'] . '.id')->map(fn ($id) => (int) $id)->all();
    }
}
