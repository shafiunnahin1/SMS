<?php

namespace App\Services\Devices;

use App\Models\{AttendanceDevice, DevicePunch};
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

// D249 ADV.1 (attendance-devices.md sections 2-3): device keys and secrets, the HMAC check and storing signed punches.
// The platform only ever sees an ID (card UID / device user-ID / QR); the fingerprint stays on the device (D35).
class AttendanceDeviceService
{
    public const WINDOW_SECONDS = 300;      // replay window
    public const STALE_DAYS = 7;            // older punches are refused (backfill is an admin upload)
    public const MAX_PUNCHES = 500;
    public const MAX_BYTES = 262144;        // 256 KB

    /** a new key pair; the secret is returned to the caller once and kept only encrypted */
    public function newKeys(): array
    {
        // 20 random characters (36^20): a clash is not expected; the unique key on key_id refuses one rather than look across tenants
        return ['dev_' . Str::lower(Str::random(20)), bin2hex(random_bytes(24))];
    }

    public static function signature(string $secret, string $timestamp, string $body): string
    {
        return hash_hmac('sha256', $timestamp . '.' . $body, $secret);
    }

    /** constant-time check of the signature and the replay window */
    public function verify(AttendanceDevice $d, ?string $timestamp, ?string $signature, string $body): bool
    {
        if ($timestamp === null || $signature === null || !ctype_digit($timestamp)) return false;
        if (abs(now()->getTimestamp() - (int) $timestamp) > self::WINDOW_SECONDS) return false;
        return hash_equals(self::signature($d->secret, $timestamp, $body), strtolower($signature));
    }

    /** @return list<array{c: string, t: string, status: string}> accepted | duplicate | stale | invalid */
    public function ingest(AttendanceDevice $d, array $punches): array
    {
        $out = [];
        $now = CarbonImmutable::now('UTC');
        foreach ($punches as $p) {
            $c = is_array($p) && is_string($p['c'] ?? null) ? trim($p['c']) : '';
            $t = is_array($p) && is_string($p['t'] ?? null) ? $p['t'] : '';
            $dir = is_array($p) ? ($p['d'] ?? 'auto') : 'auto';
            $at = $this->utc($t, $d->utc_offset_minutes);
            if ($c === '' || mb_strlen($c) > 64 || !$at || !in_array($dir, ['in', 'out', 'auto'], true) || $at->gt($now->addSeconds(self::WINDOW_SECONDS))) {
                $out[] = ['c' => $c, 't' => $t, 'status' => 'invalid'];
                continue;
            }
            if ($at->lt($now->subDays(self::STALE_DAYS))) {
                $out[] = ['c' => $c, 't' => $t, 'status' => 'stale'];
                continue;
            }
            $at = $at->format('Y-m-d H:i:s');
            if (DevicePunch::where('device_id', $d->id)->where('credential_value', $c)->where('punched_at', $at)->exists()) {
                $out[] = ['c' => $c, 't' => $t, 'status' => 'duplicate'];
                continue;
            }
            try {
                DevicePunch::create(['device_id' => $d->id, 'credential_value' => $c, 'punched_at' => $at, 'direction' => $dir, 'raw' => ['c' => $c, 't' => $t, 'd' => $dir], 'status' => 'pending']);
                $out[] = ['c' => $c, 't' => $t, 'status' => 'accepted'];
            } catch (QueryException $e) {   // the same punch twice in one batch, or a race: the unique key decides
                if (($e->errorInfo[1] ?? null) !== 1062 && !str_contains($e->getMessage(), 'UNIQUE')) throw $e;
                $out[] = ['c' => $c, 't' => $t, 'status' => 'duplicate'];
            }
        }
        $d->forceFill(['last_seen_at' => now()])->save();
        if (in_array('accepted', array_column($out, 'status'), true)) \App\Jobs\ProcessDevicePunches::dispatch($d->institution_id);   // ADV.2: processed off the request
        return $out;
    }

    /** the device's local clock (no offset in the string) minus its utc offset; an explicit offset is honoured */
    public function utc(string $t, int $offsetMinutes): ?CarbonImmutable
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(Z|[+-]\d{2}:\d{2})?$/', $t, $m)) return null;
        try {
            if (isset($m[1])) return CarbonImmutable::parse($t)->utc();
            $local = CarbonImmutable::createFromFormat('Y-m-d\TH:i:s', $t, 'UTC');
            return $local && $local->format('Y-m-d\TH:i:s') === $t ? $local->subMinutes($offsetMinutes) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** a credential in logs: the first four characters only */
    public static function mask(string $value): string
    {
        return mb_substr($value, 0, 4) . '****';
    }
}
