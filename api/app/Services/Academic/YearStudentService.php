<?php

namespace App\Services\Academic;

use App\Exceptions\BusinessException;
use App\Models\{AcademicYear, AuditLog, Enrollment, Program, Student, YearStudent};
use Illuminate\Support\Facades\DB;

// D300 (2)(3) AY.2: places in a class of a coming academic year. Admission (staff) and promotion (principal) are independent
// ways to the same place; the student keeps studying in the current year until the year switch (AY.5).
class YearStudentService
{
    public function list(AcademicYear $year, ?int $programId): array
    {
        return YearStudent::where('academic_year_id', $year->id)->where('status', '!=', 'cancelled')
            ->when($programId, fn ($q) => $q->where('program_id', $programId))
            ->with(['student.user:id,name', 'program:id,name', 'group:id,name', 'batch:id,name'])
            ->orderBy('program_id')->orderByRaw('roll_no IS NULL')->orderBy('roll_no')->orderBy('admitted_at')->orderBy('id')->get()
            ->map(fn (YearStudent $y) => $this->row($y))->values()->all();
    }

    /** One student into a class of a coming year (admission desk, or one by one) */
    public function place(AcademicYear $year, int $studentId, int $programId, ?int $groupId, string $source, ?int $actorId): YearStudent
    {
        $this->assertOpen($year);
        $program = Program::findOrFail($programId);
        if ($program->has_groups && !$groupId) throw new BusinessException('group required', 'group_required', 422);
        if (!$program->has_groups) $groupId = null;
        if ($groupId) \App\Models\AcademicGroup::findOrFail($groupId);
        $student = Student::findOrFail($studentId);
        if ($student->status !== 'active') throw new BusinessException('student not active', 'student_not_active', 422);
        if (Enrollment::where('student_id', $student->id)->where('academic_year_id', $year->id)->whereIn('status', ['active', 'pending'])->exists()) {
            throw new BusinessException('already studying in that year', 'already_in_year', 422);
        }

        return DB::transaction(function () use ($year, $student, $program, $groupId, $source, $actorId) {
            $row = YearStudent::where('academic_year_id', $year->id)->where('student_id', $student->id)->lockForUpdate()->first();
            if ($row && $row->status !== 'cancelled') throw new BusinessException('already placed', 'already_in_year', 422);
            $data = ['program_id' => $program->id, 'group_id' => $groupId, 'source' => $source, 'roll_no' => null, 'batch_id' => null,
                'enrollment_id' => null, 'status' => 'waiting', 'admitted_at' => today()->toDateString(), 'created_by' => $actorId];
            $row ? $row->update($data) : $row = YearStudent::create($data + ['academic_year_id' => $year->id, 'student_id' => $student->id]);
            AuditLog::record('year_student.' . $source, $row);
            return $row->refresh();
        });
    }

    /** The principal promotes many at once; students already placed in that year are skipped and reported */
    public function promote(AcademicYear $year, int $programId, ?int $groupId, array $studentIds, ?int $actorId): array
    {
        $this->assertOpen($year);
        $program = Program::findOrFail($programId);
        if ($program->has_groups && !$groupId) throw new BusinessException('group required', 'group_required', 422);
        $done = []; $skipped = [];
        foreach (array_unique($studentIds) as $id) {
            try {
                $done[] = $this->place($year, (int) $id, $programId, $groupId, 'promotion', $actorId)->id;
            } catch (BusinessException|\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
                $skipped[] = ['student_id' => (int) $id, 'error' => $e instanceof BusinessException ? $e->errorCode : 'not_found'];
            }
        }
        return ['promoted' => count($done), 'skipped' => $skipped];
    }

    /** A waiting place can be taken back (the record stays, as cancelled) */
    public function cancel(YearStudent $row): void
    {
        if ($row->status !== 'waiting') throw new BusinessException('not waiting', 'year_student_not_waiting', 422);
        $row->update(['status' => 'cancelled']);
        AuditLog::record('year_student.cancelled', $row);
    }

    private function assertOpen(AcademicYear $year): void
    {
        if ($year->end_date->lt(today())) throw new BusinessException('the year is over', 'academic_year_over', 422);
    }

    public function row(YearStudent $y): array
    {
        $now = Enrollment::where('student_id', $y->student_id)->whereIn('status', ['active', 'pending'])->with('batch.program:id,name')->first();
        return [
            'id' => $y->id, 'student' => ['id' => $y->student_id, 'student_id' => $y->student?->student_id, 'name' => $y->student?->user?->name],
            'program' => ['id' => $y->program_id, 'name' => $y->program?->name], 'group' => $y->group ? ['id' => $y->group->id, 'name' => $y->group->name] : null,
            'source' => $y->source, 'roll_no' => $y->roll_no, 'batch' => $y->batch ? ['id' => $y->batch->id, 'name' => $y->batch->name] : null,
            'status' => $y->status, 'admitted_at' => $y->admitted_at?->toDateString(),
            'now' => $now ? ['program' => $now->batch?->program?->name, 'batch' => $now->batch?->name, 'roll_no' => $now->roll_no] : null,
        ];
    }
}
