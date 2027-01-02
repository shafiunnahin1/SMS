<?php

namespace App\Services\Hr;

use App\Exceptions\BusinessException;
use App\Models\{AuditLog, StaffAttendanceRequest, StaffMember, Teacher, User};
use App\Services\Notifications\PresenceAnnouncer;
use App\Services\Presence\{PresenceDay, PresencePeople};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// D383 (11), (12) WIFI.6: the request of a teacher or staff member, the decision on it, and the cancelling of a wrong entry
class AttendanceRequestService
{
    public const DAYS_BACK = 3;

    public function __construct(private PresencePeople $people, private PresenceDay $day, private PayrollFreeze $freeze, private StaffAttendanceService $attendance, private PresenceAnnouncer $news) {}

    /** @param array{date:string, check_in?:?string, check_out?:?string, reason?:?string} $f */
    public function ask(User $u, array $f): StaffAttendanceRequest
    {
        [$type, $payee] = $this->people->of($u) ?? throw new BusinessException('no teacher or staff record', 'presence_not_staff', 403);
        $now = now(PresencePeople::ZONE);
        $date = $f['date'];
        [$in, $out] = [$f['check_in'] ?? null, $f['check_out'] ?? null];
        if ($date > $now->toDateString() || $date < $now->copy()->subDays(self::DAYS_BACK)->toDateString()) $this->bad('date', 'attendance_request_days');
        if (!$in && !$out) $this->bad('check_in', 'attendance_request_time');
        $this->order($in, $out);
        if ($date === $now->toDateString() && max($in ?? '', $out ?? '') > $now->format('H:i')) $this->bad($out ? 'check_out' : 'check_in', 'attendance_request_future');
        $this->open($type, $payee, $date);
        return DB::transaction(function () use ($u, $type, $payee, $date, $in, $out, $f) {
            $payee::whereKey($payee->id)->lockForUpdate()->first();   // one waiting request a day, also when the button is pressed twice
            if (StaffAttendanceRequest::asked()->where('status', 'pending')->where("{$type}_id", $payee->id)->whereDate('date', $date)->exists()) throw new BusinessException('already waiting', 'attendance_request_waiting', 409);
            $r = StaffAttendanceRequest::create(['user_id' => $u->id, "{$type}_id" => $payee->id, 'date' => $date, 'check_in' => $in, 'check_out' => $out, 'reason' => $f['reason'] ?? null, 'status' => 'pending']);
            AuditLog::record('attendance_request.sent', $r, ['new' => $r->only(['check_in', 'check_out'])]);
            $this->news->requested($r, $u);
            return $r;
        });
    }

    public function withdraw(User $u, int $id): StaffAttendanceRequest
    {
        return DB::transaction(function () use ($u, $id) {
            $r = StaffAttendanceRequest::asked()->where('user_id', $u->id)->lockForUpdate()->findOrFail($id);
            $this->waiting($r);
            $r->update(['status' => 'cancelled']);
            AuditLog::record('attendance_request.withdrawn', $r);
            return $r;
        });
    }

    /** @param array{decision:string, status?:?string, check_in?:?string, check_out?:?string, note?:?string} $f */
    public function decide(User $by, StaffAttendanceRequest $r, array $f): StaffAttendanceRequest
    {
        if (self::own($by, $r->user_id)) throw new BusinessException('own matter', 'own_matter', 403);
        return DB::transaction(function () use ($by, $r, $f) {
            $r = StaffAttendanceRequest::whereKey($r->id)->lockForUpdate()->firstOrFail();
            $this->waiting($r);   // two at once: the first one holds
            if ($f['decision'] === 'approve') $this->fill($r, $f);
            $r->update(['status' => $f['decision'] === 'approve' ? 'approved' : 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $f['note'] ?? null]);
            AuditLog::record("attendance_request.{$r->status}", $r, ['old' => ['status' => 'pending'], 'new' => ['status' => $r->status]]);
            $this->news->requestDecided($r);
            return $r;
        });
    }

    private function fill(StaffAttendanceRequest $r, array $f): void
    {
        $type = $r->payeeType();
        $payee = $this->payee($type, (int) ($r->teacher_id ?? $r->staff_id));
        $date = $r->date->toDateString();
        $this->open($type, $payee, $date);
        $row = PresenceDay::model($type)::where("{$type}_id", $payee->id)->whereDate('date', $date)->first();
        $hm = fn (?string $v) => $v ? substr($v, 0, 5) : null;
        // the times as corrected, else as asked, else as the day has them already
        $in = $hm($f['check_in'] ?? null) ?? $hm($r->check_in) ?? $hm($row?->getRawOriginal('check_in'));
        $out = $hm($f['check_out'] ?? null) ?? $hm($r->check_out) ?? $hm($row?->getRawOriginal('check_out'));
        $this->order($in, $out);
        $status = $f['status'] ?? ($in ? ($this->day->late($type, $date, "{$in}:00") ? 'late' : 'present') : ($row?->status === 'late' ? 'late' : 'present'));
        $this->attendance->save($type, ['date' => $date, 'records' => [["{$type}_id" => $payee->id, 'status' => $status, 'check_in' => $in, 'check_out' => $out]]], false);
    }

    /** a wrong entry goes; its values stay in the audit log, and only a person fills the day again */
    public function cancelEntry(User $by, string $type, int $payeeId, string $date, ?string $note): void
    {
        $payee = $this->payee($type, $payeeId);
        if (self::own($by, $payee->user_id)) throw new BusinessException('own matter', 'own_matter', 403);
        DB::transaction(function () use ($by, $type, $payee, $date, $note) {
            $payee::whereKey($payee->id)->lockForUpdate()->first();
            $row = PresenceDay::model($type)::where("{$type}_id", $payee->id)->whereDate('date', $date)->lockForUpdate()->firstOrFail();
            if ($this->freeze->holds($type, $payee->id, $date)) $this->bad('date', 'presence_payroll_closed');
            AuditLog::record('attendance.cancelled', $row, ['old' => ['date' => $date] + array_intersect_key($row->getAttributes(), array_flip(['status', 'check_in', 'check_out', 'note', 'marked_by', 'late_excused_by', 'late_excused_at', 'late_excuse_reason'])), 'new' => null]);
            $row->delete();
            StaffAttendanceRequest::create(['user_id' => $payee->user_id, "{$type}_id" => $payee->id, 'date' => $date, 'kind' => 'void', 'status' => 'approved', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);
            $this->news->edited($payee, $date);
        });
    }

    /** nobody but an admin decides on or edits the own attendance; a page tick does not make a person that admin */
    public static function own(User $by, ?int $userId): bool
    {
        return $userId !== null && (int) $by->id === (int) $userId && $by->getRawOriginal('role') !== 'admin';
    }

    private function payee(string $type, int $id): Teacher|StaffMember { return $type === 'teacher' ? Teacher::findOrFail($id) : StaffMember::findOrFail($id); }

    private function open(string $type, Teacher|StaffMember $payee, string $date): void
    {
        if (!$this->people->employed($payee, $date)) $this->bad('date', 'attendance_request_days');
        if ($this->freeze->holds($type, $payee->id, $date)) $this->bad('date', 'presence_payroll_closed');
        if ($this->people->onLeave($type, $payee, $date)) $this->bad('date', 'attendance_request_leave');
    }

    private function order(?string $in, ?string $out): void
    {
        if ($in && $out && $out <= $in) $this->bad('check_out', 'attendance_request_order');
    }

    private function waiting(StaffAttendanceRequest $r): void
    {
        if ($r->status !== 'pending') throw new BusinessException('already decided', 'presence_already_decided', 409);
    }

    private function bad(string $field, string $key): never { throw ValidationException::withMessages([$field => __("errors.{$key}")]); }
}
