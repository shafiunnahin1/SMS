<?php

namespace App\Services\Presence;

use App\Models\{MobileDevice, PresenceEvent, PresenceNetwork, User};
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;

// D383 (1) WIFI.1: what an attendance phone sends. The time of an event is the server's time minus the time passed since it on the phone's
// own counter; after a restart of the phone its clock is used, and a wrong one is left for the admin. Of the public address only the
// latest one of a router is kept (WIFI.3).
class PresenceIngest
{
    public function __construct(private PresenceSettings $settings, private PresencePeople $people, private PresenceDay $day) {}

    /** @return array<int, array{id: string, status: string}> */
    public function take(MobileDevice $phone, User $u, array $events, CarbonImmutable $sentAt, ?string $ip): array
    {
        $now = CarbonImmutable::now();
        $phone->forceFill(['attendance_seen_at' => $now])->save();
        if ($this->settings->mode() === 'off') return array_map(fn ($e) => ['id' => $e['id'], 'status' => 'off'], $events);
        [$type, $payee] = $this->people->of($u);
        $routers = PresenceNetwork::whereIn('id', array_column($events, 'router_id'))->get()->keyBy('id');
        $wrongClock = abs($now->getTimestamp() - $sentAt->getTimestamp()) > (int) config('presence.clock_tolerance_seconds');
        $out = $dates = [];
        foreach ($events as $e) {
            $age = $e['age_seconds'] ?? null;
            $at = $age !== null ? $now->subSeconds((int) $age) : CarbonImmutable::parse($e['occurred_at'])->setTimezone(config('app.timezone'));
            $suspect = $age === null && ($wrongClock || $at->gt($now->addSeconds((int) config('presence.clock_tolerance_seconds'))));
            $status = $this->one($phone, $u, $type, $payee, $e, $at, $suspect, $routers->get($e['router_id']), $now, $sentAt, $ip);
            if ($status === 'saved') $dates[PresencePeople::dateOf($at)] = true;
            $out[] = ['id' => $e['id'], 'status' => $status];
        }
        foreach (array_keys($dates) as $date) $this->day->settle((string) $date, $u->id);
        return $out;
    }

    private function one(MobileDevice $phone, User $u, string $type, $payee, array $e, CarbonImmutable $at, bool $suspect, ?PresenceNetwork $router, CarbonImmutable $now, CarbonImmutable $sentAt, ?string $ip): string
    {
        if (!$router || ($router->revoked_at && $at->gt($router->revoked_at))) return 'unknown_router';
        // not from an event of `out`: that phone is already on another network
        if ($e['event'] !== 'out' && !$suspect && !$router->revoked_at) $this->address($router, $e, $at, $now, $sentAt, $ip);
        if ($e['event'] === 'seen') return 'seen';
        if (!$suspect && $at->lt($now->subDays((int) config('presence.max_age_days')))) return 'too_old';
        // nothing is kept about a holiday or an approved leave (mobile-app.md section 9 (3), (10))
        if (!$suspect && in_array($this->day->blocked($type, $payee, PresencePeople::dateOf($at)), ['holiday', 'leave', 'not_employed'], true)) return 'not_working_day';
        try {
            PresenceEvent::create(['user_id' => $u->id, 'event' => $e['event'], 'occurred_at' => $at, 'received_at' => $now, 'source' => $e['source'],
                'presence_network_id' => $router->id, 'mobile_device_id' => $phone->id, 'client_uuid' => strtolower($e['id']), 'clock_suspect' => $suspect]);
        } catch (UniqueConstraintViolationException) {
            return 'duplicate';
        }
        return $suspect ? 'review' : 'saved';
    }

    public static function isPublic(?string $ip): bool { return $ip && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false; }

    /** IPv4 and IPv6 apart; never a private or container address */
    private function address(PresenceNetwork $router, array $e, CarbonImmutable $at, CarbonImmutable $now, CarbonImmutable $sentAt, ?string $ip): void
    {
        $fresh = (int) config('presence.fresh_seconds');
        if (abs($now->getTimestamp() - $at->getTimestamp()) > $fresh || abs($sentAt->getTimestamp() - CarbonImmutable::parse($e['occurred_at'])->getTimestamp()) > $fresh) return;
        if (!self::isPublic($ip)) return;
        $v = str_contains($ip, ':') ? 'last_ipv6' : 'last_ipv4';
        $router->forceFill([$v => $ip, "{$v}_at" => $now])->save();
    }
}
