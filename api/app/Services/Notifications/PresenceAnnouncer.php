<?php

namespace App\Services\Notifications;

use App\Models\{MobileDevice, StaffMember, Teacher, User};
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

    /** another phone waits for the admin */
    public function phoneWaiting(MobileDevice $phone, User $u): void
    {
        $this->bell->later($this->admins($u->id), 'request_waiting', 'bell.request_presence_phone', ['name' => $u->name], ['of' => 'presence_phone'], "request-presence_phone:{$phone->id}:" . now()->getTimestamp());
    }

    /** @param 'approved'|'refused'|'revoked' $state */
    public function phoneDecided(MobileDevice $phone, string $state): void
    {
        $this->bell->later([(int) $phone->user_id], 'access_changed', "bell.presence_phone_{$state}", [], [], "presence_phone_{$state}:{$phone->id}:" . now()->getTimestamp());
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
