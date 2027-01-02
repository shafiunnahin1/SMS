<?php

namespace App\Services\Notifications;

use App\Models\{DepartmentDuty, DepartmentDutyAssignment, DepartmentMembership, MobileDevice, StaffAttendanceRequest, StaffMember, Teacher, User};
use App\Services\DepartmentDutyPermissionService;
use App\Services\Presence\PresencePeople;
use App\Services\SmsService;
use App\Support\{BanglaFormat, Tenancy};
use Carbon\CarbonImmutable;

// D383 (6) WIFI.1: a teacher or staff member hears of the own attendance - check in, check out, and an entry made or changed by hand.
// The time only, never that it was late and never a reason; about check in and check out only on the day itself.
class PresenceAnnouncer
{
    use FindsPeople;

    public function __construct(private Bell $bell) {}

    /** @param string $time 'HH:MM:SS' */
    public function checkedIn(string $type, Teacher|StaffMember $payee, string $date, string $time): void { $this->own('presence_in', $type, $payee, $date, $time, ''); }

    public function checkedOut(string $type, Teacher|StaffMember $payee, string $date, string $time): void { $this->own('presence_out', $type, $payee, $date, $time, ":{$time}"); }

    private function own(string $what, string $type, Teacher|StaffMember $payee, string $date, string $time, string $key): void
    {
        if (!$payee->user_id || $date !== today(PresencePeople::ZONE)->toDateString()) return;
        $this->bell->later([(int) $payee->user_id], $what, "bell.{$what}", ['time' => $this->time($payee, $time)], ['date' => $date], "{$what}:{$type}:{$payee->id}:{$date}{$key}");
    }

    public function edited(Teacher|StaffMember $payee, string $date): void
    {
        if ($payee->user_id) $this->bell->later([(int) $payee->user_id], 'presence_edited', 'bell.presence_edited', ['date' => CarbonImmutable::parse($date)->format('d/m/Y')], ['date' => $date], "presence_edited:{$payee->user_id}:{$date}:" . now()->getTimestamp());
    }

    /** D383 (11) WIFI.6: everyone who may enter this attendance, else the admins; never with the reason */
    public function requested(StaffAttendanceRequest $r, User $u): void
    {
        $to = array_values(array_unique([...$this->deciders('t-att', $u->id), ...$this->dutyHolders("staff.{$r->payeeType()}_attendance.store", $u->id)])) ?: $this->admins();
        $this->bell->later($to, 'request_waiting', 'bell.request_staff_attendance', ['name' => $u->name], ['of' => 'attendance', 'kind' => $r->payeeType()], "request-staff_attendance:{$r->id}");
    }

    public function requestDecided(StaffAttendanceRequest $r): void
    {
        if ($r->user_id) $this->bell->later([(int) $r->user_id], 'presence_request', "bell.presence_request_{$r->status}", ['date' => $r->date->format('d/m/Y')], ['date' => $r->date->toDateString()], "presence_request:{$r->id}");
    }

    /** @return int[] who holds the key by an active duty of an active department (D90, checked by the same service as the routes) */
    private function dutyHolders(string $key, int $but): array
    {
        $out = [];
        foreach (DepartmentDuty::where('status', 'active')->whereJsonContains('permission_keys', $key)->get(['id', 'department_id']) as $duty) {
            $members = DepartmentMembership::whereIn('id', DepartmentDutyAssignment::where('duty_id', $duty->id)->where('status', 'active')->select('membership_id'))->pluck('user_id');
            foreach (User::inTenant()->whereIn('id', $members)->where('id', '!=', $but)->get() as $u) {
                if (app(DepartmentDutyPermissionService::class)->has($u, (int) $duty->department_id, $key)) $out[] = (int) $u->id;
            }
        }
        return $out;
    }

    /** another phone waits for the admin */
    public function phoneWaiting(MobileDevice $phone, User $u): void
    {
        $this->bell->later($this->admins($u->id), 'request_waiting', 'bell.request_presence_phone', ['name' => $u->name], ['of' => 'phone'], "request-presence_phone:{$phone->id}:" . now()->getTimestamp());
    }

    /** @param 'approved'|'refused'|'revoked' $state */
    public function phoneDecided(MobileDevice $phone, string $state): void
    {
        $text = $phone->isBrowser() && $state === 'approved' ? 'bell.presence_browser_approved' : "bell.presence_phone_{$state}";   // WIFI.3
        $this->bell->later([(int) $phone->user_id], 'access_changed', $text, [], [], "presence_phone_{$state}:{$phone->id}:" . now()->getTimestamp());
    }

    /** 09:52 -> 9:52 AM, in the digits of the person's language */
    private function time(Teacher|StaffMember $payee, string $time): string
    {
        $u = User::inTenant()->find($payee->user_id);
        $text = CarbonImmutable::parse($time)->format('g:i A');
        if (!$u || app(SmsService::class)->localeFor($u, Tenancy::current()) !== 'bn') return $text;
        [$h, $rest] = [(int) substr($time, 0, 2), substr($text, 0, -3)];
        $part = match (true) { $h < 4 => 'রাত', $h < 6 => 'ভোর', $h < 12 => 'সকাল', $h < 15 => 'দুপুর', $h < 18 => 'বিকেল', $h < 20 => 'সন্ধ্যা', default => 'রাত' };
        return $part . ' ' . BanglaFormat::digits($rest);
    }
}
