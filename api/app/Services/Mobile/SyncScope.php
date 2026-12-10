<?php

namespace App\Services\Mobile;

use App\Models\{Attendance, Batch, Enrollment, ParentStudent, Program, Student, Subject, Teacher, User};
use App\Services\AcademicStructureService;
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
 *
 * An entity is [table, query(): Builder, row(Model): array, key: ?callable(Builder): array]. `key` adds fields to the
 * membership fingerprint when a row's visible content lives in a table without updated_at (a student's name is on users).
 */
class SyncScope
{
    public function __construct(private AcademicStructureService $academic) {}

    /** @return string[] entity names, in snapshot order (parents before children) */
    public function entityNames(User $user): array
    {
        return array_keys($this->entities($user));
    }

    /** @return array<string, array{table: string, query: callable, row: callable, key: ?callable}> */
    public function entities(User $user): array
    {
        return match ($user->role) {
            'admin'      => $this->academicSet(null, null, attendance: false),
            'accountant' => array_intersect_key($this->academicSet(null, null, attendance: false), array_flip(['programs', 'batches'])),
            'teacher'    => $this->forTeacher($user),
            'parent'     => $this->forStudents(ParentStudent::where('parent_user_id', $user->id)->pluck('student_id')->all()),
            'student'    => $this->forStudents(Student::where('user_id', $user->id)->pluck('id')->all()),
            default      => [],
        };
    }

    private function forTeacher(User $user): array
    {
        $teacher = Teacher::where('user_id', $user->id)->first();
        $batchIds = $teacher ? $this->academic->batchesOf($teacher)->pluck('id')->all() : [];
        return $this->academicSet($batchIds, null, attendance: true);
    }

    private function forStudents(array $studentIds): array
    {
        $batchIds = Enrollment::whereIn('student_id', $studentIds)->where('status', 'active')->pluck('batch_id')->unique()->values()->all();
        return $this->academicSet($batchIds, $studentIds, attendance: true);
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
        $q = ($entity['query'])();
        $keys = $entity['key'] ? ($entity['key'])($q) : $q->orderBy($entity['table'] . '.id')->pluck($entity['table'] . '.id')->all();
        return substr(hash('sha256', implode(',', $keys)), 0, 32);
    }

    /** @return int[] the ids the phone may keep; anything else is removed from the phone */
    public function ids(array $entity): array
    {
        return ($entity['query'])()->orderBy($entity['table'] . '.id')->pluck($entity['table'] . '.id')->map(fn ($id) => (int) $id)->all();
    }
}
