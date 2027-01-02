<?php

namespace App\Services\Hr;

use App\Models\{LeaveApplication, StaffAttendance, StaffMember, Teacher, TeacherAttendance};
use App\Support\Tenancy;
use Carbon\CarbonImmutable;

class AttendanceSummary
{
    public function __construct(private HrCalendar $calendar, private LeaveService $leaves) {}

    /** D383 (13) WIFI.6: the working days of a month, up to today, that nobody entered anything for. They count as absent; this only names them.
     *  D400 (3): only from the day the institution counts attendance from.
     *  @return string[] */
    public function unmarked(string $type, int $id, string $month): array
    {
        return $this->days($type, $id, $month)['unmarked'];
    }

    /** the day from which a working day without an entry counts as absent; null = always (D400 (3)) */
    public static function countsFrom(): ?string
    {
        return data_get(Tenancy::current()?->settings ?? [], 'payroll.attendance_from');
    }

    public function forPayee(string $type, int $id, string $month): array
    {
        if (!in_array($type, ['teacher','staff'], true)) abort(422);
        $type === 'teacher' ? Teacher::findOrFail($id) : StaffMember::findOrFail($id);
        return array_intersect_key($this->days($type, $id, $month), array_flip(['working_days','present_days','absent_days','leave_days','lwp_days','late_count']));
    }

    /**
     * Every working day of the month in exactly one group: present, leave, absent (with an entry, or `unmarked`: nobody entered anything), or not counted
     * at all. D400 (3): a day after today without an entry, and a day before $from without one, are never absent. `leave_marks` are days entered as leave
     * without an approved application (and `excused_late_count`, D400 (4), the late days that are not counted as late); they stay absent as before and are only counted here to be seen.
     */
    public function days(string $type, int $id, string $month, string|null|false $from = false): array
    {
        if ($from === false) $from = self::countsFrom();
        $result = array_fill_keys(['working_days','present_days','absent_days','leave_days','lwp_days','late_count','excused_late_count','leave_marks','uncounted_days'], 0) + ['unmarked' => []];
        $payee = $type === 'teacher' ? Teacher::withTrashed()->find($id) : StaffMember::withTrashed()->find($id);
        if (!$payee) return $result;
        $start = CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth();
        $end = $start->endOfMonth();
        if ($payee->joining_date && $payee->joining_date->gt($start)) $start = CarbonImmutable::parse($payee->joining_date);
        if ($payee->leaving_date && $payee->leaving_date->lt($end)) $end = CarbonImmutable::parse($payee->leaving_date);
        if ($start->gt($end)) return $result;
        $first = $start->toDateString(); $last = $end->toDateString(); $today = now('Asia/Dhaka')->toDateString();
        $approved = LeaveApplication::where('status', 'approved')->where($type === 'teacher' ? 'user_id' : 'staff_id', $type === 'teacher' ? $payee->user_id : $payee->id)
            ->where('from_date', '<=', $last)->where('to_date', '>=', $first)->get();
        $leaveDates = [];
        foreach ($approved as $leave) {
            $snapshot = $this->leaves->snapshot($leave);
            foreach ($snapshot['dates'] as $date) if ($date >= $first && $date <= $last) $leaveDates[$date] = $snapshot['is_paid'];
        }
        $dates = array_unique([...$this->calendar->dates($first, $last), ...array_keys($leaveDates)]);
        $model = $type === 'teacher' ? TeacherAttendance::class : StaffAttendance::class;
        $marks = $model::where($type.'_id', $id)->whereBetween('date', [$first,$last])->get()->keyBy(fn ($row) => $row->date->toDateString());
        foreach ($dates as $date) {
            $result['working_days']++;
            $status = $marks->get($date)?->status;
            if (array_key_exists($date, $leaveDates)) {
                $result['leave_days']++; if (!$leaveDates[$date]) $result['lwp_days']++;
            } elseif (in_array($status, ['present','late'], true)) {
                $result['present_days']++; if ($status === 'late') $result[$marks->get($date)->lateExcused() ? 'excused_late_count' : 'late_count']++;   // D400 (4)
            } elseif ($status === null && ($date > $today || ($from !== null && $date < $from))) {
                if ($date <= $today) $result['uncounted_days']++;
            } else {
                $result['absent_days']++;
                if ($status === null) $result['unmarked'][] = $date;
                if ($status === 'leave') $result['leave_marks']++;
            }
        }
        return $result;
    }
}
