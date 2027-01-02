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
        $this->syncYear($year, $programId);   // D317: payments and refunds since the last look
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
            // D317 (A): a student admitted (paid) before the promotion is promoted on the same place
            if ($row && $source === 'promotion' && in_array($row->status, YearStudent::OPEN, true) && !$row->promoted_at) {
                if ((int) $row->program_id !== $program->id) throw new BusinessException('placed in another class', 'already_in_year', 422);
                $row->update(['promoted_at' => now(), 'promoted_by' => $actorId, 'promotion_kind' => 'regular']);
                AuditLog::record('year_student.promotion', $row);
                app(\App\Services\Notifications\StudentAnnouncer::class)->promotedToYear($row);   // D365 PUSH.3
                return $this->sync($row->refresh());
            }
            if ($row && $row->status !== 'cancelled') throw new BusinessException('already placed', 'already_in_year', 422);
            $data = ['program_id' => $program->id, 'group_id' => $groupId, 'source' => $source, 'roll_no' => null, 'batch_id' => null,
                'enrollment_id' => null, 'status' => 'waiting', 'admitted_at' => today()->toDateString(), 'created_by' => $actorId,
                'promoted_at' => $source === 'promotion' ? now() : null, 'promoted_by' => $source === 'promotion' ? $actorId : null,
                'promotion_kind' => $source === 'promotion' ? 'regular' : null, 'special_reason' => null];
            $row ? $row->update($data) : $row = YearStudent::create($data + ['academic_year_id' => $year->id, 'student_id' => $student->id]);
            AuditLog::record('year_student.' . $source, $row);
            if ($source === 'promotion') app(\App\Services\Notifications\StudentAnnouncer::class)->promotedToYear($row);   // D365 PUSH.3
            return $this->sync($row->refresh());
        });
    }

    /**
     * D332/D333 NYA.4: a new student's direct admission - placed as an admission, marked direct (stays confirmed, paid or not), with
     * the roll given (unique among the open places of that class and year) or else the next by serial
     */
    public function placeDirect(AcademicYear $year, int $studentId, int $programId, ?int $groupId, ?int $roll, ?int $actorId): YearStudent
    {
        $row = $this->place($year, $studentId, $programId, $groupId, 'admission', $actorId);
        $taken = YearStudent::where('academic_year_id', $year->id)->where('program_id', $programId)->where('status', '!=', 'cancelled')->where('id', '!=', $row->id)
            ->when($groupId, fn ($q) => $q->where('group_id', $groupId));   // D351 RPG.1: unique within the class + group + year
        if ($roll !== null && (clone $taken)->where('roll_no', $roll)->lockForUpdate()->exists()) throw new BusinessException('roll taken', 'roll_taken', 422);
        $row->update(['admitted_direct' => true, 'roll_no' => $roll ?? ((int) (clone $taken)->lockForUpdate()->max('roll_no') + 1), 'roll_manual' => $roll !== null]);
        return $this->sync($row->refresh());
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
        if ($done) app(YearSwitchService::class)->afterPromotion($year, YearStudent::whereIn('id', $done)->pluck('student_id')->all());   // D399 YR.1
        return ['promoted' => count($done), 'skipped' => $skipped];
    }

    /**
     * D317 (A): the state of an open place - confirmed once it has its promotion (when it needs one) and its admission payment
     * (when the class has an admission fee), in either order. A repeat or a newcomer needs no promotion.
     */
    public function sync(YearStudent $y): YearStudent
    {
        if (!in_array($y->status, YearStudent::OPEN, true)) return $y;
        if ($y->admitted_direct) {   // D333 NYA.4: a direct admission stays confirmed, paid or not (the fee stays as dues)
            if ($y->status !== 'confirmed') $y->update(['status' => 'confirmed']);
            return $y;
        }
        $promoted = !$this->needsPromotion($y) || $y->promoted_at !== null;
        $fee = app(\App\Services\FeeService::class)->placeAdmission($y);
        $state = $promoted && $fee['paid'] ? 'confirmed' : ($fee['required'] && $fee['paid'] ? 'pending_paid' : ($y->promoted_at ? 'promoted_awaiting_admission' : 'waiting'));
        if ($state !== $y->status) {
            $y->update(['status' => $state]);
            if (auth()->id()) AuditLog::record('year_student.state', $y, ['status' => $state]);   // the nightly switch has no user
        }
        return $y;
    }

    public function syncYear(AcademicYear $year, ?int $programId = null): void
    {
        YearStudent::where('academic_year_id', $year->id)->whereIn('status', YearStudent::OPEN)->when($programId, fn ($q) => $q->where('program_id', $programId))
            ->with(['student', 'year'])->orderBy('id')->get()->each(fn ($y) => $this->sync($y));
    }

    /** D317: a student who studied here in an earlier year and now moves to another class needs a promotion; a repeat or a newcomer does not */
    public function needsPromotion(YearStudent $y): bool
    {
        if ($y->source === 'repeat') return false;
        $prev = $this->previousClass($y);
        return $prev !== null && $prev !== (int) $y->program_id;
    }

    /** D399 YR.1: why a place does not move when its year has started; null = it moves. An unpaid admission fee holds only a newcomer. */
    public function notReady(YearStudent $y): ?string
    {
        if ($y->promoted_at || $y->source === 'repeat' || $y->admitted_direct) return null;
        $prev = $this->previousClass($y);
        if ($prev !== null) return $prev === (int) $y->program_id ? null : 'not_promoted';
        return $y->status === 'confirmed' || app(\App\Services\FeeService::class)->placeAdmission($y)['paid'] ? null : 'admission_fee';
    }

    private function previousClass(YearStudent $y): ?int
    {
        $prev = Enrollment::where('student_id', $y->student_id)->whereIn('status', ['active', 'pending', 'completed', 'promoted'])
            ->where(fn ($q) => $q->where('academic_year_id', '!=', $y->academic_year_id)->orWhereNull('academic_year_id'))->orderByDesc('id')->value('program_id');
        return $prev === null ? null : (int) $prev;
    }

    /** D317 (C)(a): a place that waits for its promotion is promoted on a written reason; it is marked special */
    public function specialPromote(YearStudent $y, string $reason, ?int $actorId): YearStudent
    {
        if (!in_array($y->status, YearStudent::OPEN, true)) throw new BusinessException('not an open place', 'year_student_not_open', 422);
        if ($y->promoted_at) throw new BusinessException('already promoted', 'already_promoted', 422);
        $y->update(['promoted_at' => now(), 'promoted_by' => $actorId, 'promotion_kind' => 'special', 'special_reason' => $reason]);
        AuditLog::record('year_student.special_promotion', $y, ['promotion_kind' => 'special']);   // the reason stays on the row, not in the log
        app(\App\Services\Notifications\StudentAnnouncer::class)->promotedToYear($y);   // D365 PUSH.3
        $y = $this->sync($y->refresh());
        app(YearSwitchService::class)->afterPromotion($y->year, [$y->student_id]);   // D399 YR.1
        return $y->refresh();
    }

    /** D317 (C)(b): the receipts paid for a place (to refund them through the refund page after a cancel) */
    public function receipts(YearStudent $y): array
    {
        $fees = app(\App\Services\FeeService::class);
        return \App\Models\FeeCategory::where('completes_admission', true)->get()
            ->flatMap(fn ($c) => $fees->paymentsWithoutClass($y->student, $c, $c->frequency === 'once' ? 'once' : $y->year->start_date->format('Y'), $y))
            ->filter(fn ($p) => \App\Support\Money::toPaisa($p->paid_amount) > 0 && $p->receipt_no !== null)->pluck('receipt_no')->unique()->sort()->values()->all();
    }

    /** A place not yet in the new year can be taken back (the record stays, as cancelled) */
    public function cancel(YearStudent $row): void
    {
        if (!in_array($row->status, YearStudent::OPEN, true)) throw new BusinessException('not waiting', 'year_student_not_waiting', 422);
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
            'source' => $y->source, 'roll_no' => $y->roll_no, 'batch' => $y->batch ? \App\Support\SectionName::shown($y->batch) + ['id' => $y->batch->id, 'name' => $y->batch->name] : null,
            'status' => $y->status, 'admitted_at' => $y->admitted_at?->toDateString(),
            'promoted_at' => $y->promoted_at?->toDateTimeString(), 'promotion_kind' => $y->promotion_kind, 'special_reason' => $y->special_reason,   // D317
            'due' => in_array($y->status, YearStudent::OPEN, true) ? app(\App\Services\FeeService::class)->placeAdmission($y)['due'] : '0.00',   // D317 (E): admission fee still due
            'now' => $now ? ['program' => $now->batch?->program?->name, 'batch' => \App\Support\SectionName::short($now->batch), 'roll_no' => $now->roll_no] : null,
        ];
    }
}
