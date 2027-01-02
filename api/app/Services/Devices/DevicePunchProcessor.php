<?php

namespace App\Services\Devices;

use App\Models\{Attendance, Batch, DevicePunch, Enrollment, LeaveApplication, PersonCredential, StaffAttendance, StaffMember, StudentLeaveRequest, Teacher, TeacherAttendance};
use App\Services\Hr\LeaveService;
use App\Support\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

// D249 ADV.2 (attendance-devices.md section 4): one stored punch -> attendance. Never guessed:
//  1. a second punch of the same card within 60 s is a `duplicate`;
//  2. an unknown card stays `unmatched` until a person names it (never put on anyone by guess);
//  3. a student's first "in" of the Dhaka day is classified against the start of their batch's period that day: up to the grace
//     (settings.devices.grace_minutes, 10) present, up to 60 minutes late, later - or no / several batches scheduled - left for
//     review (`matched`: the person is known, a human decides);
//  4. a row already there (taken by hand or earlier) is never changed - manual attendance always wins; an approved leave writes `leave`;
//  5. a teacher / staff member: check_in = first punch, check_out = last punch of the day; late after settings.devices.staff_start + grace.
class DevicePunchProcessor
{
    public const DEBOUNCE_SECONDS = 60;
    public const REVIEW_MINUTES = 60;
    private const DAYS = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'];

    public function __construct(private LeaveService $leaves, private \App\Services\Hr\PayrollFreeze $freeze, private \App\Services\Notifications\PresenceAnnouncer $news) {}

    /** process the pending punches of the current institution (oldest first); @return int how many were looked at */
    public function processPending(int $limit = 1000): int
    {
        $n = 0;
        DevicePunch::where('status', 'pending')->orderBy('punched_at')->orderBy('id')->limit($limit)->get()->each(function ($p) use (&$n) { $this->process($p); $n++; });
        return $n;
    }

    public function process(DevicePunch $p): string
    {
        return DB::transaction(function () use ($p) {
            $p = DevicePunch::whereKey($p->id)->lockForUpdate()->firstOrFail();
            if (!in_array($p->status, ['pending', 'unmatched'], true)) return $p->status;
            $at = CarbonImmutable::parse($p->getRawOriginal('punched_at'), 'UTC');
            if ($this->isRepeat($p, $at)) return $this->mark($p, 'duplicate');
            $c = PersonCredential::where('value', $p->credential_value)->where('is_active', true)->orderBy('id')->first();
            if (!$c) return $this->mark($p, 'unmatched');
            $p->forceFill(['person_type' => $c->person_type, 'person_id' => $c->person_id]);
            $local = $at->setTimezone('Asia/Dhaka');
            return $this->mark($p, $c->person_type === 'student' ? $this->student($p, $c->person_id, $local) : $this->staff($c->person_type, $c->person_id, $local, $p));
        });
    }

    private function isRepeat(DevicePunch $p, CarbonImmutable $at): bool
    {
        return DevicePunch::where('credential_value', $p->credential_value)->where('id', '!=', $p->id)->where('status', '!=', 'duplicate')
            ->whereBetween('punched_at', [$at->subSeconds(self::DEBOUNCE_SECONDS)->format('Y-m-d H:i:s'), $at->format('Y-m-d H:i:s')])
            ->where(fn ($q) => $q->where('punched_at', '<', $at->format('Y-m-d H:i:s'))->orWhere('id', '<', $p->id))->exists();
    }

    private function student(DevicePunch $p, int $studentId, CarbonImmutable $local): string
    {
        $date = $local->toDateString();
        if ($p->direction === 'out' || $this->earlierToday($p, $local)) return 'processed';   // only the first "in" decides; the rest is a record
        $day = self::DAYS[$local->dayOfWeek];
        $slots = [];
        foreach (Batch::whereIn('id', Enrollment::where('student_id', $studentId)->where('status', 'active')->pluck('batch_id'))->get() as $b) {
            foreach ((array) $b->schedule as $s) if (($s['day'] ?? null) === $day && !empty($s['start'])) $slots[] = [$b, $s['start']];
        }
        if (count($slots) !== 1) return 'matched';                                            // no or several periods today: a person decides
        [$batch, $start] = $slots[0];
        $mins = ($local->getTimestamp() - CarbonImmutable::parse($date . ' ' . $start, 'Asia/Dhaka')->getTimestamp()) / 60;
        $grace = $this->setting('grace_minutes', 10);
        $status = $mins <= $grace ? 'present' : ($mins <= self::REVIEW_MINUTES ? 'late' : null);
        if ($status === null) return 'matched';
        if (StudentLeaveRequest::where('student_id', $studentId)->where('status', 'approved')->where('from_date', '<=', $date)->where('to_date', '>=', $date)->exists()) $status = 'leave';
        $exists = Attendance::where('student_id', $studentId)->where('batch_id', $batch->id)->whereDate('date', $date)->exists();
        if (!$exists) {
            Attendance::create(['student_id' => $studentId, 'program_id' => $batch->program_id, 'batch_id' => $batch->id, 'date' => $date, 'status' => $status, 'note' => 'device', 'taken_by' => null]);
            if ($status !== 'leave' && $date === today('Asia/Dhaka')->toDateString()) \App\Jobs\AnnounceAttendanceJob::dispatch([$studentId => $status], $date, $batch->id, now()->getTimestamp(), (int) \App\Support\Tenancy::current()->id)->afterCommit();   // D365 PUSH.3
        }
        return 'processed';
    }

    private function staff(string $type, int $id, CarbonImmutable $local, DevicePunch $p): string
    {
        $date = $local->toDateString();
        $time = $local->format('H:i:s');
        $payee = $type === 'teacher' ? Teacher::find($id) : StaffMember::find($id);
        if (!$payee) return 'matched';
        if ($this->freeze->holds($type, $id, $date)) return 'matched';                        // D383 (13): the pay of that month is approved, a person decides
        $model = $type === 'teacher' ? TeacherAttendance::class : StaffAttendance::class;
        $row = $model::where($type . '_id', $id)->whereDate('date', $date)->first();
        if ($row && $row->marked_by !== null) return 'processed';                             // marked by hand: never changed
        if ($this->onLeave($type, $payee, $date)) return 'processed';
        if (!$row && \App\Models\StaffAttendanceRequest::voided($type, $id, $date)) return 'matched';     // D383 (12) WIFI.6: cancelled by hand
        if (!$row) {
            $startAt = app(\App\Services\Presence\PresenceSettings::class)->start($type, null, $date);   // D386 (2): the hours of that date, else settings.devices.staff_start
            $late = $startAt && preg_match('/^\d{2}:\d{2}$/', $startAt)
                && ($local->getTimestamp() - CarbonImmutable::parse($date . ' ' . $startAt, 'Asia/Dhaka')->getTimestamp()) / 60 > $this->setting('grace_minutes', 10);
            $model::create([$type . '_id' => $id, 'date' => $date, 'status' => $late ? 'late' : 'present', 'check_in' => $time, 'note' => 'device', 'marked_by' => null]);
            $this->news->checkedIn($type, $payee, $date, $time);   // D383 (6)
            return 'processed';
        }
        $in = $row->getRawOriginal('check_in');
        if ($in === null || $time < $in) $row->forceFill(['check_in' => $time, 'check_out' => $row->getRawOriginal('check_out') ?? $in])->save();
        elseif ($time > $in && ($row->getRawOriginal('check_out') === null || $time > $row->getRawOriginal('check_out'))) $row->forceFill(['check_out' => $time])->save();
        if ($row->wasChanged('check_out') && $payee->user_id) {
            \App\Jobs\AnnounceCheckOutJob::dispatch($type, $id, $date, (string) $row->getAttributes()['check_out'], (int) Tenancy::current()->id)->delay($local->addMinutes(\App\Jobs\AnnounceCheckOutJob::WAIT_MINUTES))->afterCommit();
        }
        return 'processed';
    }

    private function onLeave(string $type, $payee, string $date): bool
    {
        foreach (LeaveApplication::where('status', 'approved')->where($type === 'teacher' ? 'user_id' : 'staff_id', $type === 'teacher' ? $payee->user_id : $payee->id)
            ->where('from_date', '<=', $date)->where('to_date', '>=', $date)->get() as $leave) {
            if (in_array($date, $this->leaves->snapshot($leave)['dates'], true)) return true;
        }
        return false;
    }

    private function earlierToday(DevicePunch $p, CarbonImmutable $local): bool
    {
        $from = $local->startOfDay()->utc()->format('Y-m-d H:i:s');
        return DevicePunch::where('person_type', $p->person_type)->where('person_id', $p->person_id)->where('id', '!=', $p->id)
            ->whereIn('status', ['processed', 'matched'])->where('direction', '!=', 'out')
            ->where('punched_at', '>=', $from)->where('punched_at', '<', $local->utc()->format('Y-m-d H:i:s'))->exists();
    }

    private function mark(DevicePunch $p, string $status): string
    {
        $p->forceFill(['status' => $status, 'processed_at' => now()] + ($status === 'unmatched' ? ['person_type' => null, 'person_id' => null] : []))->save();
        return $status;
    }

    private function setting(string $key, $default)
    {
        return data_get(Tenancy::current()->settings, 'devices.' . $key, $default);
    }
}
