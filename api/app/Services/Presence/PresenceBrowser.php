<?php

namespace App\Services\Presence;

use App\Exceptions\BusinessException;
use App\Models\{AuditLog, MobileDevice, PresenceEvent, PresenceNetwork, User};
use App\Services\Notifications\PresenceAnnouncer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// D383 (3), (5) WIFI.3: attendance from a browser (an iPhone has no other way) - only by a button. A browser cannot read the router's
// address, so the request must come from the public address an approved Android phone on a saved router showed in the last minutes. The
// browser is known by a secret in a cookie that no script can read; only its hash is kept, and it opens nothing without the login.
// The person's one attendance device: the first is approved by itself, another one by the admin. The visitor's address is never stored.
class PresenceBrowser
{
    public const COOKIE = 'presence_browser';

    public function __construct(private PresenceSettings $settings, private PresencePeople $people, private PresenceDay $day, private PresencePhones $phones, private PresenceAnnouncer $news) {}

    public static function secret(Request $request): ?string
    {
        $v = $request->cookie(self::COOKIE);
        return is_string($v) && $v !== '' ? $v : null;
    }

    public function on(): bool
    {
        $s = $this->settings->all();
        return $s['mode'] !== 'off' && $s['browser'];
    }

    /** approved | pending | refused | revoked | replaced, or null: this browser is not registered for this person */
    public function status(User $u, ?string $secret): ?string
    {
        $b = $this->find($secret);
        return !$b || $b->user_id !== $u->id ? null : ($b->isRevoked() ? 'revoked' : $b->attendance_status);
    }

    /** @return array{0: string, 1: string} the status and the secret for the cookie */
    public function enroll(User $u, ?string $secret, bool $agreed): array
    {
        $this->allowed($u);
        return DB::transaction(function () use ($u, $secret, $agreed) {
            User::inTenant()->whereKey($u->id)->lockForUpdate()->firstOrFail();   // two calls at once: only one device is the first
            $here = $this->find($secret);
            if ($here && $here->user_id === $u->id) return [$this->status($u, $secret), $secret];
            if ($here && $here->attendance_status === 'approved' && !$here->isRevoked()) throw new BusinessException('the browser of another person', 'presence_phone_taken', 409);
            if (!$agreed) throw new BusinessException('the person has not agreed', 'presence_consent_needed', 422);
            $secret = Str::random(64);
            $mine = MobileDevice::where('user_id', $u->id);
            // one browser waits at a time: asking again from another one takes its place, and the admin is told once
            $b = (clone $mine)->where('platform', MobileDevice::WEB)->where('attendance_status', 'pending')->whereNull('revoked_at')->first();
            $again = $b !== null;
            $first = !(clone $mine)->whereNotNull('attendance_status')->exists();
            $b ??= new MobileDevice(['user_id' => $u->id, 'device_uuid' => (string) Str::uuid(), 'platform' => MobileDevice::WEB, 'app_version' => 'web']);
            $b->forceFill(['attendance_status' => $first ? 'approved' : 'pending', 'attendance_status_at' => now(), 'attendance_key_hash' => PresencePhones::hash($secret), 'attendance_seen_at' => now(), 'last_seen_at' => now()])->save();
            AuditLog::record('consent.presence.acknowledged', $b, ['browser' => true]);
            AuditLog::record('presence.phone_registered', $b, ['status' => $b->attendance_status, 'browser' => true]);
            if (!$first && !$again) $this->news->phoneWaiting($b, $u);
            return [$b->attendance_status, $secret];
        });
    }

    /** the button: check in or check out, now */
    public function mark(User $u, ?string $secret, string $event, ?string $ip): void
    {
        [$type, $payee] = $this->allowed($u);
        if ($this->status($u, $secret) !== 'approved') throw new BusinessException('not the approved browser', 'presence_browser_unknown', 409);
        $browser = $this->find($secret);
        $browser->forceFill(['attendance_seen_at' => now(), 'last_seen_at' => now()])->save();
        $router = $this->router($ip);
        if (!$router) throw new BusinessException('not the address of a router', 'presence_not_school', 422);
        $now = CarbonImmutable::now();
        $date = PresencePeople::dateOf($now);
        if (in_array($this->day->blocked($type, $payee, $date), ['holiday', 'leave', 'not_employed'], true)) throw new BusinessException('no working day', 'presence_day_off', 422);
        if ($event === 'out' && !$this->day->compute($this->day->events($date), $u->id)['in']) throw new BusinessException('no check in yet', 'presence_not_in_yet', 422);
        PresenceEvent::create(['user_id' => $u->id, 'event' => $event, 'occurred_at' => $now, 'received_at' => $now, 'source' => 'browser',
            'presence_network_id' => $router->id, 'mobile_device_id' => $browser->id, 'client_uuid' => (string) Str::uuid(), 'clock_suspect' => false]);
        $this->day->settle($date, $u->id);
    }

    /** the saved router whose latest public address, still fresh, is this one (IPv6: the same /64) */
    public function router(?string $ip): ?PresenceNetwork
    {
        if (!PresenceIngest::isPublic($ip)) return null;
        $v6 = str_contains($ip, ':');
        $column = $v6 ? 'last_ipv6' : 'last_ipv4';
        $part = fn (string $a) => substr((string) inet_pton($a), 0, $v6 ? 8 : 4);
        return PresenceNetwork::active()->whereNotNull($column)->where("{$column}_at", '>=', now()->subMinutes((int) config('presence.browser_minutes')))->orderBy('id')->get()
            ->first(fn ($n) => $part($n->{$column}) === $part($ip));
    }

    /** @return array{0: string, 1: \App\Models\Teacher|\App\Models\StaffMember} */
    private function allowed(User $u): array
    {
        $who = $u->headOfficeId === null ? $this->people->of($u) : null;
        if (!$who) throw new BusinessException('no teacher or staff record', 'presence_not_staff', 403);
        if (!$this->on()) throw new BusinessException('browser attendance is off', 'presence_browser_off', 409);
        return $who;
    }

    private function find(?string $secret): ?MobileDevice
    {
        return $secret ? MobileDevice::where('platform', MobileDevice::WEB)->where('attendance_key_hash', PresencePhones::hash($secret))->first() : null;
    }
}
