<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Jobs\{AnnounceAttendanceJob, NotifyAbsentParentsJob};
use App\Models\{Attendance, Batch, BatchTeacher, Enrollment, Holiday, Student, Teacher, User};
use App\Support\{Tenancy, TenantBulk};
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// docs/templates/laravel-core-files.md "AttendanceService (Revision 7)": the unit is batch + date; every student must be actively
// enrolled in THAT batch; holidays block only school/college. One upsert per save (TenantBulk re-checks every row's institution).
class AttendanceService
{
    /** $data = { batch_id, date, records: [{student_id, status, note?}] } */
    public function saveBulk(array $data): array
    {
        $institution = Tenancy::current();
        $batch = Batch::findOrFail($data['batch_id']);
        $date = $data['date'];

        if (in_array($institution->institution_type, ['school', 'college'], true) && Holiday::where('date', $date)->exists()) {
            throw new BusinessException("Holiday: {$date}", 'holiday_date', 422, ['date' => $date]);
        }

        $enrolled = Enrollment::where('batch_id', $batch->id)->where('status', 'active')
            ->whereIn('student_id', collect($data['records'])->pluck('student_id'))->pluck('student_id')->flip();
        $before = Attendance::where('batch_id', $batch->id)->where('date', $date)->whereIn('student_id', $enrolled->keys())->get(['student_id', 'status', 'taken_by'])->keyBy('student_id');
        $absent = [];

        DB::transaction(function () use ($data, $batch, $date, $enrolled, $institution, &$absent) {
            $rows = [];
            foreach ($data['records'] as $r) {
                if (!$enrolled->has($r['student_id'])) {
                    throw new BusinessException("Student #{$r['student_id']} not enrolled", 'not_enrolled', 422, ['student' => $r['student_id'], 'batch' => term('batch')]);
                }
                $rows[] = ['institution_id' => $institution->id, 'student_id' => $r['student_id'], 'batch_id' => $batch->id, 'date' => $date,
                           'program_id' => $batch->program_id, 'status' => $r['status'], 'taken_by' => auth()->id(), 'note' => $r['note'] ?? null, 'created_at' => now()];
                if ($r['status'] === 'absent') $absent[] = $r['student_id'];
            }
            TenantBulk::upsert(Attendance::class, $rows, ['institution_id', 'student_id', 'batch_id', 'date'], ['program_id', 'status', 'taken_by', 'note']);
        });

        // the alerts are built in the queue, not in the request: saving a sheet stays a fixed handful of queries (AttendanceBulkQueryCountTest)
        // D197 AAD.3: a student on approved leave gets no absent SMS, whatever the sheet says
        if ($absent) $absent = array_values(array_diff($absent, array_keys(\App\Models\StudentLeaveRequest::onLeave($absent, $date))));
        // D365 PUSH.3 (part 4): the bell speaks of a changed status only. Told present and now absent: told again; absent on the last sheet too: known
        $was = fn (int $id) => $before->get($id)?->status;
        $back = array_values(array_filter($absent, fn ($id) => in_array($was($id), ['present', 'late'], true)));
        $known = array_values(array_filter($absent, fn ($id) => $was($id) === 'absent' && $before[$id]->taken_by));
        if ($absent) NotifyAbsentParentsJob::dispatch($absent, $date, $batch->id, $institution->id, $back, $known, now()->getTimestamp())->afterCommit();
        // a sheet of an earlier day filled in late is no news; a correction of what was written is
        $here = collect($data['records'])->filter(fn ($r) => in_array($r['status'], ['present', 'late'], true) && $was($r['student_id']) !== $r['status'] && ($date === today()->toDateString() || $was($r['student_id'])))
            ->mapWithKeys(fn ($r) => [(int) $r['student_id'] => $r['status']])->all();
        if ($here) AnnounceAttendanceJob::dispatch($here, $date, $batch->id, now()->getTimestamp(), $institution->id)->afterCommit();
        return ['saved' => count($data['records']), 'absent_count' => count($absent)];
    }

    /** Admin: every batch. Teacher: the batches they are in charge of or teach a subject in (Step 4.3 Done When). */
    public function canTake(User $user, Batch $batch): bool
    {
        if ($user->role === 'admin') return true;
        if ($user->role !== 'teacher') return false;
        $teacher = Teacher::where('user_id', $user->id)->first(['id']);
        return $teacher && ((int) $batch->teacher_id === $teacher->id || BatchTeacher::where('batch_id', $batch->id)->where('teacher_id', $teacher->id)->exists());
    }

    /** NotifyAbsentParentsJob: one SMS per absent student's guardian, in the guardian's language, and a bell row for each parent (D365
     *  BELL.1: once per student, batch and day, whatever the SMS setting; none when the sheet was corrected meanwhile).
     *  PUSH.3: $back were present or late before and are told again; $known were told with the last sheet */
    public function notifyAbsentParents(array $studentIds, string $date, Batch $batch, array $back = [], array $known = [], int $moment = 0): void
    {
        $when = Carbon::parse($date)->format('d/m/Y');
        $sms = app(SmsService::class);
        $absent = Attendance::where('batch_id', $batch->id)->where('date', $date)->where('status', 'absent')->whereIn('student_id', $studentIds)->pluck('student_id')->flip();
        Student::with(['user:id,name', 'parents'])->whereIn('id', $studentIds)->get()->each(function (Student $s) use ($when, $batch, $sms, $absent, $date, $back, $known, $moment) {
            $parent = $s->parents->firstWhere('pivot.is_primary', true) ?? $s->parents->first();
            $prefs = $parent?->notification_preferences ?? [];
            if (($prefs['sms'] ?? true) && ($prefs['absent_alert'] ?? true)) {
                $name = $s->user?->name ?? $s->student_id;
                $text = app(\App\Services\Sms\SmsTemplates::class)->text('absent_alert', ['name' => $name, 'date' => $when, 'batch' => \App\Support\SectionName::sms($batch, \App\Support\SectionName::applies())], $sms->localeFor($parent, Tenancy::current()));
                app(\App\Services\Sms\SmsEventPolicy::class)->dispatch('attendance_absent', $s->guardian_phone, $text);   // D208
            }
            if ($absent->has($s->id) && !in_array($s->id, $known)) app(\App\Services\Notifications\Bell::class)->later($s->parents->modelKeys(), 'attendance_absent', 'bell.absent',
                ['name' => $s->user?->name ?? $s->student_id, 'date' => $when, 'batch' => \App\Support\SectionName::title($batch)], ['student_id' => $s->id, 'date' => $date], "absent:{$batch->id}:{$date}:{$s->id}" . (in_array($s->id, $back) ? ":{$moment}" : ''));
        });
    }

    /** Monthly summary for a student, optionally one batch. A date RANGE, so the index on `date` is used. */
    public function getStudentSummary(int $studentId, string $month, ?int $batchId = null): array
    {
        [$from, $to] = $this->monthRange($month);
        $records = Attendance::where('student_id', $studentId)->whereBetween('date', [$from, $to])
            ->when($batchId, fn ($q) => $q->where('batch_id', $batchId))->get();
        $total = $records->count();
        $present = $records->where('status', 'present')->count();
        return [
            'month' => $month, 'total_days' => $total, 'present' => $present,
            'absent' => $records->where('status', 'absent')->count(), 'late' => $records->where('status', 'late')->count(),
            'leave' => $records->where('status', 'leave')->count(),
            'percentage' => $total > 0 ? round($present / $total * 100, 2) : 0,
            'daily_records' => $records->keyBy(fn ($r) => $r->date->toDateString()),
        ];
    }

    /** One grouped query for the whole batch; students come from enrollments */
    public function getBatchReport(int $batchId, string $month): Collection
    {
        [$from, $to] = $this->monthRange($month);
        $counts = Attendance::where('batch_id', $batchId)->whereBetween('date', [$from, $to])
            ->selectRaw('student_id, status, COUNT(*) AS n')->groupBy('student_id', 'status')->get()->groupBy('student_id');
        return Student::with('user')->inBatch($batchId)->active()->get()->map(function (Student $s) use ($counts, $month) {
            $c = ($counts[$s->id] ?? collect())->pluck('n', 'status');
            $total = (int) $c->sum();
            $present = (int) ($c['present'] ?? 0);
            return ['student' => $s, 'summary' => ['month' => $month, 'total_days' => $total, 'present' => $present,
                'absent' => (int) ($c['absent'] ?? 0), 'late' => (int) ($c['late'] ?? 0), 'leave' => (int) ($c['leave'] ?? 0),
                'percentage' => $total > 0 ? round($present / $total * 100, 2) : 0]];
        });
    }

    private function monthRange(string $month): array
    {
        $start = Carbon::parse($month . '-01');
        return [$start->copy()->startOfMonth()->toDateString(), $start->copy()->endOfMonth()->toDateString()];
    }
}
