<?php

namespace App\Services\Mobile;

use App\Models\User;
use App\Support\Tenancy;
use Carbon\Carbon;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * D276 RM.2: the opaque cursor of the change feed and the snapshot's page token. Encrypted with the app key, so the phone
 * can neither read nor forge it. It holds the time the data was read from (`t`) and, per entity, the membership fingerprint
 * (`h`); it is bound to the institution, the user and the role. Anything that does not fit - another user, another role,
 * a broken value or one older than `mobile.sync.cursor_max_days` - is null, and the caller answers 410 cursor_expired.
 */
class SyncCursor
{
    public function encode(User $user, Carbon $t, array $hashes, array $extra = []): string
    {
        return Crypt::encryptString(json_encode(['v' => 1, 'i' => Tenancy::current()->id, 'u' => $user->id, 'r' => $user->role,
            't' => $t->copy()->utc()->format('Y-m-d\TH:i:s\Z'), 'h' => $hashes] + $extra));
    }

    public function decode(?string $value, User $user): ?array
    {
        if (!is_string($value) || $value === '' || strlen($value) > 8192) return null;
        try {
            $data = json_decode(Crypt::decryptString($value), true);
        } catch (DecryptException) {
            return null;
        }
        if (!is_array($data) || ($data['v'] ?? null) !== 1 || ($data['i'] ?? null) !== Tenancy::current()->id
            || ($data['u'] ?? null) !== $user->id || ($data['r'] ?? null) !== $user->role || !is_array($data['h'] ?? null)) return null;
        try {
            $t = Carbon::createFromFormat('Y-m-d\TH:i:s\Z', (string) ($data['t'] ?? ''), 'UTC');
        } catch (\Throwable) {
            return null;
        }
        if (!$t || $t->gt(now()->addMinute()) || $t->lt(now()->subDays((int) config('mobile.sync.cursor_max_days')))) return null;
        $data['t'] = $t;
        return $data;
    }
}
