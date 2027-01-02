<?php

namespace App\Services\Mobile;

use App\Models\{Institution, User};
use App\Support\Tenancy;
use Carbon\Carbon;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * D276 RM.2: the opaque cursor of the change feed and the snapshot's page token. Encrypted with the app key, so the phone
 * can neither read nor forge it. It holds the time the data was read from (`t`) and, per entity, the membership fingerprint
 * (`h`); it is bound to the institution, the user and the role. Anything that does not fit - another user, another role,
 * a broken value or one older than `mobile.sync.cursor_max_days` - is null, and the caller answers 410 cursor_expired.
 *
 * Two clocks: `t` is MySQL's own time, as `updated_at` (ON UPDATE CURRENT_TIMESTAMP) is stamped in the MySQL session's
 * zone, which need not be the app's (APP_TIMEZONE) - rows are compared with `t` only. `at` is the app's UTC time of issue,
 * used for the age limit alone.
 */
class SyncCursor
{
    private const DB_TIME = '/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z/';

    /** MySQL's current time in its session zone, read through the current institution's own row (no tenant data) */
    public function dbNow(): string
    {
        return (string) Institution::whereKey(Tenancy::current()->id)->toBase()->selectRaw('CURRENT_TIMESTAMP(0) as n')->value('n');
    }

    public function encode(User $user, string $dbTime, array $hashes, array $extra = []): string
    {
        return Crypt::encryptString(json_encode(['v' => 2, 'i' => Tenancy::current()->id, 'u' => $user->id, 'r' => $user->role,
            't' => $dbTime, 'at' => now()->utc()->format('Y-m-d\TH:i:s\Z'), 'h' => $hashes] + $extra));
    }

    public function decode(?string $value, User $user): ?array
    {
        if (!is_string($value) || $value === '' || strlen($value) > 8192) return null;
        try {
            $data = json_decode(Crypt::decryptString($value), true);
        } catch (DecryptException) {
            return null;
        }
        if (!is_array($data) || ($data['v'] ?? null) !== 2 || ($data['i'] ?? null) !== Tenancy::current()->id
            || ($data['u'] ?? null) !== $user->id || ($data['r'] ?? null) !== $user->role || !is_array($data['h'] ?? null)
            || !is_string($data['t'] ?? null) || !preg_match(self::DB_TIME, $data['t'])) return null;
        try {
            $at = Carbon::createFromFormat('Y-m-d\TH:i:s\Z', (string) ($data['at'] ?? ''), 'UTC');
        } catch (\Throwable) {
            return null;
        }
        if (!$at || $at->gt(now()->addMinute()) || $at->lt(now()->subDays((int) config('mobile.sync.cursor_max_days')))) return null;
        return $data;
    }

    /** `t` minus some seconds, still in MySQL's zone (plain wall-clock arithmetic, no zone conversion) */
    public static function before(string $dbTime, int $seconds): string
    {
        return Carbon::createFromFormat('Y-m-d H:i:s', $dbTime, 'UTC')->subSeconds($seconds)->format('Y-m-d H:i:s');
    }
}
