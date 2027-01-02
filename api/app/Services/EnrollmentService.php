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
            if ($batch->group_id) \App\Models\AcademicGroup::whereKey($batch->group_id)->lockForUpdate()->first();   // D296 GRP.5: a group-wide roll sequence
            $count = Enrollment::where('batch_id', $batch->id)->whereIn('status', ['active', 'pending'])->lockForUpdate()->count();
            if ($batch->max_capacity && $count >= $batch->max_capacity) {
                throw ValidationException::withMessages(['batch_id' => "এই batch-এ সর্বোচ্চ {$batch->max_capacity} জন ভর্তি করা যাবে"]);
            }

            $roll = $data['roll_no'] ?? null;
            if ($roll !== null) $this->assertRollFree($batch->id, (int) $roll);
            else $roll = max((int) Enrollment::whereIn('batch_id', $this->rollBatchIds($batch->id))->whereIn('status', ['active', 'pending'])->max('roll_no'), $this->lastMainRoll($batch)) + 1;   // D295 (3), GRP.5

            $enrollment = Enrollment::create([
                'student_id'          => $student->id,
                'program_id'          => $batch->program_id,
                'batch_id'            => $batch->id,
                'academic_year_id'    => $data['academic_year_id'] ?? $batch->academic_year_id,
                'session_label'       => $this->sessionLabel($student, $batch, $data),   // D349 YE.4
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

    /**
     * D349 YE.4: the SSC/HSC session of an enrollment. A first-stage class (9 / 11) starts it: SSC from the start year of the academic
     * year, HSC from the admission date's year (the board sets that date); a final-stage class (10 / 12) keeps the student's earlier
     * label of the same exam, else the year before. Y-(Y+1), e.g. 2024-25. No board stage = no label.
     */
    public function sessionLabel(Student $student, Batch $batch, array $data = []): ?string
    {
        $stage = \App\Models\Program::whereKey($batch->program_id)->value('board_stage');
        if (!$stage) return null;
        [$exam, $part] = explode('_', $stage);
        $yearId = $data['academic_year_id'] ?? $batch->academic_year_id;
        $yearStart = $yearId ? \App\Models\AcademicYear::whereKey($yearId)->value('start_date') : null;
        $base = (int) \Illuminate\Support\Carbon::parse($yearStart ?? ($data['enrolled_at'] ?? today()))->format('Y');
        if ($part === 'first') {
            $y = $exam === 'hsc' ? (int) \Illuminate\Support\Carbon::parse($data['enrolled_at'] ?? $student->admission_date ?? today())->format('Y') : $base;
            return $y . '-' . substr((string) ($y + 1), -2);
        }
        $earlier = \App\Models\Enrollment::where('student_id', $student->id)->whereNotNull('session_label')
            ->whereIn('program_id', \App\Models\Program::where('board_stage', "{$exam}_first")->select('id'))->orderByDesc('id')->value('session_label');
        return $earlier ?? (($base - 1) . '-' . substr((string) $base, -2));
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
            if (!empty($data['optional_subject_id'])) $this->assertOptionalSubject($enrollment, (int) $data['optional_subject_id']);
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
            $new = $this->enroll($from->student, $to, $data + ['fee_override' => $from->fee_override]);
            if ((int) $from->program_id === (int) $to->program_id) app(\App\Services\Notifications\Announcer::class)->sectionChanged($from->student, $to);   // D365 PUSH.3
            return $new;
        });
    }

    /**
     * D399 YR.2: the SAME enrollment goes to another section of its class and year, so its dues, payments and marks stay with it; the days
     * already marked in the list it leaves follow it, so its register stays whole. Room and rolls are checked once all have moved.
     * @param array<int, array{enrollment: Enrollment, batch: Batch, roll: int}> $moves
     */
    public function moveSections(array $moves): void
    {
        DB::transaction(function () use ($moves) {
            $to = collect($moves)->pluck('batch')->keyBy('id');
            Batch::whereIn('id', $to->keys())->orderBy('id')->lockForUpdate()->get();
            foreach ($moves as $m) {
                [$e, $b] = [$m['enrollment'], $m['batch']];
                if ((int) $e->program_id !== (int) $b->program_id) throw new \App\Exceptions\BusinessException('section of another class', 'section_not_of_class', 422);
                [$from, $old] = [(int) $e->batch_id, $e->roll_no];
                $e->update(['batch_id' => $b->id, 'roll_no' => $m['roll']]);
                $there = \App\Models\Attendance::where('student_id', $e->student_id)->where('batch_id', $b->id)->pluck('date')->map->toDateString()->all();
                \App\Models\Attendance::where('student_id', $e->student_id)->where('batch_id', $from)->where('date', '>=', $e->enrolled_at->toDateString())
                    ->whereNotIn('date', $there)->update(['batch_id' => $b->id]);
                \App\Models\AuditLog::record('enrollment.section_changed', $e, ['from_batch_id' => $from, 'to_batch_id' => $b->id, 'old_roll' => $old, 'new_roll' => $e->roll_no]);
                if ($e->is_primary) $this->syncCache($e->student()->first());
            }
            $seated = Enrollment::whereIn('batch_id', $to->keys())->whereIn('status', ['active', 'pending'])->selectRaw('batch_id, COUNT(*) AS n')->groupBy('batch_id')->pluck('n', 'batch_id');
            foreach ($to as $b) {
                if ($b->max_capacity && ($seated[$b->id] ?? 0) > $b->max_capacity) throw new \App\Exceptions\BusinessException('the section is full', 'section_full', 422, ['section' => $b->name, 'max' => $b->max_capacity]);
            }
            $this->assertRollsUnique(array_column($moves, 'enrollment'));
        });
    }

    /** D399 YR.2: many section rolls at once, checked together afterwards (a swap works). @param array<int, int> $rolls enrollment id => roll */
    public function setRolls(array $rolls): void
    {
        DB::transaction(function () use ($rolls) {
            $changed = [];
            foreach (Enrollment::whereIn('id', array_keys($rolls))->lockForUpdate()->get() as $e) {
                $old = $e->roll_no;
                if ($old !== null && (int) $old === $rolls[$e->id]) continue;
                $e->update(['roll_no' => $rolls[$e->id]]);
                $this->auditRoll($e, $old);
                if ($e->is_primary) $this->syncCache($e->student()->first());
                $changed[] = $e;
            }
            $this->assertRollsUnique($changed);
        });
    }

    private function assertRollsUnique(array $changed): void
    {
        foreach (collect($changed)->groupBy('batch_id') as $batchId => $es) {
            $held = Enrollment::with('student.user:id,name')->whereIn('batch_id', $this->rollBatchIds((int) $batchId))->whereIn('status', ['active', 'pending'])
                ->whereIn('roll_no', $es->pluck('roll_no')->filter()->all())->get()->groupBy('roll_no');
            foreach ($held as $roll => $two) {
                if ($two->count() < 2) continue;
                $other = $two->first(fn ($e) => !$es->contains('id', $e->id)) ?? $two->first();
                throw ValidationException::withMessages(['roll_no' => __('messages.roll_taken', ['roll' => $roll, 'name' => $other->student?->user?->name])]);
            }
        }
    }

    /** D399 YR.2: the last main roll of the section's class, group and year (0 = the class has no main rolls, or the section numbers its own) */
    private function lastMainRoll(Batch $b): int
    {
        if ($b->own_rolls || !$b->academic_year_id || !in_array(Tenancy::current()->institution_type, self::SINGLE, true)) return 0;
        $main = \App\Models\YearStudent::where('academic_year_id', $b->academic_year_id)->where('program_id', $b->program_id)->where('group_id', $b->group_id)->where('status', '!=', 'cancelled')->max('roll_no');
        if ($main === null) return 0;
        $class = Batch::where('academic_year_id', $b->academic_year_id)->where('program_id', $b->program_id)->where('group_id', $b->group_id)->where('own_rolls', false)->select('id');
        return max((int) $main, (int) Enrollment::whereIn('batch_id', $class)->whereIn('status', ['active', 'pending'])->max('roll_no'));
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
            // D296 GRP.5: with one sequence across the group, the other sections' rolls are taken too
            $others = Enrollment::with('student.user:id,name')->whereIn('batch_id', array_diff($this->rollBatchIds($batch->id), [$batch->id]))
                ->whereIn('status', ['active', 'pending'])->whereNotNull('roll_no')->get();
            foreach ($others as $o) { $current->put($o->id, $o); $seen[$o->roll_no] = $o->id; }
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

    /**
     * D295 (2) / D296 GRP.5: the batches whose rolls form one sequence - the batch itself, or every section of its group when the
     * institution chose 'one roll sequence across a group'.
     */
    private function rollBatchIds(int $batchId): array
    {
        $b = Batch::find($batchId, ['id', 'program_id', 'group_id', 'academic_year_id']);
        if (!$b?->group_id || app(\App\Services\InstitutionSettings::class)->rollScope(Tenancy::current()) !== 'group') return [$batchId];
        return Batch::where('program_id', $b->program_id)->where('group_id', $b->group_id)
            ->where('academic_year_id', $b->academic_year_id)->pluck('id')   // D399: last year's examinees still hold theirs
            ->map(fn ($v) => (int) $v)->all();
    }

    /** D295 (2): two active/pending enrollments of one batch (or group, GRP.5) never share a roll; the error names who holds it */
    private function assertRollFree(int $batchId, int $roll, array $exceptIds = []): void
    {
        $holder = Enrollment::with('student.user:id,name')->whereIn('batch_id', $this->rollBatchIds($batchId))->whereIn('status', ['active', 'pending'])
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

    /** D296 GRP.3: a 4th subject is an optional subject of this class, common or of this section's group */
    private function assertOptionalSubject(Enrollment $e, int $subjectId): void
    {
        $s = \App\Models\Subject::find($subjectId);
        $groupId = $e->batch()->value('group_id');
        if (!$s || !$s->is_optional || (int) $s->program_id !== (int) $e->program_id || !$s->forGroup($groupId ? (int) $groupId : null)) {   // D308
            throw ValidationException::withMessages(['optional_subject_id' => __('messages.optional_subject_invalid')]);
        }
    }
}
