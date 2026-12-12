<?php

namespace App\Services;

use App\Models\{Batch, Enrollment, Student};
use App\Support\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// docs/modules/academic-structure.md "The Five Rules": enrollments are the truth of batch membership;
// students.program_id / batch_id / roll_no are a cache of the primary active enrollment, written ONLY here.
class EnrollmentService
{
    /** Types where a student may hold only ONE active enrollment */
    private const SINGLE = ['school', 'college'];

    public function enroll(Student $student, Batch $batch, array $data = []): Enrollment
    {
        return DB::transaction(function () use ($student, $batch, $data) {
            $type = Tenancy::current()->institution_type;

            // D275: a pending (admission incomplete) enrollment holds its seat like an active one
            $active = $student->enrollments()->whereIn('status', ['active', 'pending'])->lockForUpdate()->get();

            if ($active->contains('batch_id', $batch->id)) {
                throw ValidationException::withMessages(['batch_id' => 'এই Student ইতিমধ্যে এই batch-এ আছে']);
            }
            if (in_array($type, self::SINGLE, true) && $active->isNotEmpty()) {
                throw ValidationException::withMessages(['batch_id' => 'আগে বর্তমান ভর্তি শেষ করুন (transfer বা promotion ব্যবহার করুন)']);
            }
            Batch::whereKey($batch->id)->lockForUpdate()->first();   // D295 (3): one admission at a time per batch for the roll
            $count = Enrollment::where('batch_id', $batch->id)->whereIn('status', ['active', 'pending'])->lockForUpdate()->count();
            if ($batch->max_capacity && $count >= $batch->max_capacity) {
                throw ValidationException::withMessages(['batch_id' => "এই batch-এ সর্বোচ্চ {$batch->max_capacity} জন ভর্তি করা যাবে"]);
            }

            $roll = $data['roll_no'] ?? null;
            if ($roll !== null) $this->assertRollFree($batch->id, (int) $roll);
            else $roll = (int) Enrollment::where('batch_id', $batch->id)->whereIn('status', ['active', 'pending'])->max('roll_no') + 1;   // D295 (3)

            $enrollment = Enrollment::create([
                'student_id'          => $student->id,
                'program_id'          => $batch->program_id,
                'batch_id'            => $batch->id,
                'academic_year_id'    => $data['academic_year_id'] ?? $batch->academic_year_id,
                'roll_no'             => $roll,
                'optional_subject_id' => $data['optional_subject_id'] ?? null,
                'fee_override'        => $data['fee_override'] ?? null,
                'enrolled_at'         => $data['enrolled_at'] ?? today(),
                'is_primary'          => $active->where('status', 'active')->isEmpty(),
                'status'              => 'active',
            ]);
            // D275 ADF.2: a new admission (`admission` => true) waits while a fee that completes admission applies to its class
            if (($data['admission'] ?? false) && app(\App\Services\Admission\AdmissionCompletionService::class)->requiredCategories($enrollment->load('batch'))->isNotEmpty()) {
                $enrollment->update(['status' => 'pending', 'is_primary' => false]);
            }

            $this->syncCache($student);
            return $enrollment;
        });
    }

    /** $status: dropped | completed | transferred | promoted - the row stays (history), it is never deleted */
    public function end(Enrollment $enrollment, string $status, ?string $note = null): void
    {
        if (!in_array($status, ['dropped', 'completed', 'transferred', 'promoted'], true)) {
            throw ValidationException::withMessages(['status' => 'Unknown enrollment end status']);
        }
        DB::transaction(function () use ($enrollment, $status, $note) {
            $enrollment->update(['status' => $status, 'left_at' => today(), 'is_primary' => false, 'note' => $note]);

            $student = $enrollment->student;
            // promote the oldest remaining active enrollment to primary
            $next = $student->activeEnrollments()->orderBy('enrolled_at')->orderBy('id')->first();
            if ($next && !$student->primaryEnrollment()->exists()) {
                $next->update(['is_primary' => true]);
            }
            $this->syncCache($student);
        });
    }

    /** PUT /enrollments/{id}: roll, fee override, optional subject of an ACTIVE enrollment; the primary one refreshes the cache */
    public function updateDetails(Enrollment $enrollment, array $data): Enrollment
    {
        if ($enrollment->status !== 'active') throw new \App\Exceptions\BusinessException('enrollment not active', 'enrollment_not_active', 422);
        return DB::transaction(function () use ($enrollment, $data) {
            $old = $enrollment->roll_no;
            if (array_key_exists('roll_no', $data) && $data['roll_no'] !== null && (int) $data['roll_no'] !== (int) $old) {
                Batch::whereKey($enrollment->batch_id)->lockForUpdate()->first();
                $this->assertRollFree($enrollment->batch_id, (int) $data['roll_no'], [$enrollment->id]);
            }
            $enrollment->update(array_intersect_key($data, array_flip(['roll_no', 'fee_override', 'optional_subject_id', 'note'])));
            $this->auditRoll($enrollment, $old);
            $this->syncCache($enrollment->student);
            return $enrollment->fresh();
        });
    }

    /** Move within the same institution: Section A -> Section B, or batch change */
    public function transfer(Enrollment $from, Batch $to, array $data = []): Enrollment
    {
        return DB::transaction(function () use ($from, $to, $data) {
            $this->end($from, 'transferred');
            return $this->enroll($from->student, $to, $data + ['fee_override' => $from->fee_override]);
        });
    }

    /** The ONLY place that writes students.program_id / batch_id / roll_no */
    public function syncCache(Student $student): void
    {
        $primary = $student->primaryEnrollment()->first();
        $student->forceFill([
            'program_id' => $primary?->program_id,
            'batch_id'   => $primary?->batch_id,
            'roll_no'    => $primary?->roll_no,
        ])->saveQuietly();
    }

    /**
     * D295 (4): PUT /batches/{id}/rolls - a whole section's rolls in ONE transaction. The final set is checked together,
     * so a swap (5<->7) works; any bad row saves nothing.
     * @param array<int, array{enrollment_id:int, roll_no:int|null}> $rows
     */
    public function saveRolls(Batch $batch, array $rows): int
    {
        return DB::transaction(function () use ($batch, $rows) {
            Batch::whereKey($batch->id)->lockForUpdate()->first();
            $current = Enrollment::with('student.user:id,name')->where('batch_id', $batch->id)->whereIn('status', ['active', 'pending'])->lockForUpdate()->get()->keyBy('id');
            $final = $current->mapWithKeys(fn ($e) => [$e->id => $e->roll_no])->all();
            foreach ($rows as $i => $r) {
                if (!$current->has($r['enrollment_id'])) {
                    throw \Illuminate\Validation\ValidationException::withMessages(["rolls.$i.enrollment_id" => __('validation.exists', ['attribute' => 'enrollment'])]);
                }
                $final[$r['enrollment_id']] = $r['roll_no'];
            }
            $seen = [];
            foreach ($final as $id => $roll) {
                if ($roll === null) continue;
                if (isset($seen[$roll])) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['rolls' => __('messages.roll_taken', ['roll' => $roll, 'name' => $current[$seen[$roll]]->student?->user?->name])]);
                }
                $seen[$roll] = $id;
            }
            $changed = 0;
            foreach ($rows as $r) {
                $e = $current[$r['enrollment_id']];
                $old = $e->roll_no;
                if ((int) $old === (int) $r['roll_no'] && ($old === null) === ($r['roll_no'] === null)) continue;
                $e->update(['roll_no' => $r['roll_no']]);
                $this->auditRoll($e, $old);
                if ($e->is_primary) $this->syncCache($e->student()->first());
                $changed++;
            }
            return $changed;
        });
    }

    /** D295 (2): two active/pending enrollments of one batch never share a roll; the error names who holds it */
    private function assertRollFree(int $batchId, int $roll, array $exceptIds = []): void
    {
        $holder = Enrollment::with('student.user:id,name')->where('batch_id', $batchId)->whereIn('status', ['active', 'pending'])
            ->where('roll_no', $roll)->whereNotIn('id', $exceptIds)->first();
        if ($holder) {
            throw \Illuminate\Validation\ValidationException::withMessages(['roll_no' => __('messages.roll_taken', ['roll' => $roll, 'name' => $holder->student?->user?->name])]);
        }
    }

    /** D295 (5): every roll change is audited (old, new, who - AuditLog::record takes the user) */
    private function auditRoll(Enrollment $e, $old): void
    {
        if ((string) $old === (string) $e->roll_no) return;
        \App\Models\AuditLog::record('enrollment.roll_changed', $e, ['old_roll' => $old, 'new_roll' => $e->roll_no, 'batch_id' => $e->batch_id]);
    }
}
