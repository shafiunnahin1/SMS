<?php

namespace App\Services\Push;

use App\Models\{Institution, MobileDevice, User};
use App\Support\Tenancy;
use Illuminate\Support\Facades\DB;

// D365 (2)-(3) PUSH.1: which phone (or browser, D378) gets a person's push messages when they use the IPS Live app or the site, with the web session. One
// push token belongs to one person: when somebody else signs in on the phone it moves to them. Nothing here returns or logs a token (D38).
// The platform's own people have no institution; their browsers are in PlatformPush (D378 WPUSH.3).
class PushPhones
{
    public function __construct(private PlatformPush $platform) {}

    /** Registers the phone the app runs on (a null token: no permission or no token yet). False = this phone was revoked. */
    public function register(User $u, array $data): bool
    {
        if ($u->institution_id === null) return $this->platform->register($u, $data);
        // two calls at once (the app sends when the page opens and again when Google gives a token) end in one row
        $phone = MobileDevice::firstOrCreate(['user_id' => $u->id, 'device_uuid' => $data['device_uuid']],
            ['platform' => $data['platform'], 'app_version' => $data['app_version'], 'last_seen_at' => now()]);
        if ($phone->isRevoked()) return false;
        $token = $data['push_token'] ?? null;
        DB::transaction(function () use ($phone, $data, $token) {
            // the same app install of another person, in any institution: they left this phone
            if ($token) MobileDevice::anyInstitution()->where('push_token', $token)->where('id', '!=', $phone->id)->update(self::none());
            if ($phone->push_token !== $token) $phone->forceFill(['push_token' => $token, 'push_token_updated_at' => now()]);
            $phone->forceFill(['platform' => $data['platform'], 'app_version' => $data['app_version'], 'last_seen_at' => now()])->save();
        });
        return true;
    }

    public function forget(User $u, string $deviceUuid): void
    {
        if ($u->institution_id === null) {
            $this->platform->forget($u, $deviceUuid);
            return;
        }
        MobileDevice::where('user_id', $u->id)->where('device_uuid', $deviceUuid)->whereNotNull('push_token')->update(self::none());
    }

    /** every phone of one person; also called from the central host, so the person's institution is bound here */
    public function forgetAll(User $u): void
    {
        if ($u->institution_id === null) $this->platform->forget($u);
        $i = $u->institution_id ? Institution::find($u->institution_id) : null;
        if ($i) Tenancy::as($i, fn () => MobileDevice::where('user_id', $u->id)->whereNotNull('push_token')->update(self::none()));
    }

    /** phones on which the app was not opened for a long time, in every institution */
    public function forgetIdle(int $days): int
    {
        return MobileDevice::anyInstitution()->whereNotNull('push_token')->where('last_seen_at', '<', now()->subDays($days))->update(self::none()) + $this->platform->forgetIdle($days);
    }

    private static function none(): array { return ['push_token' => null, 'push_token_updated_at' => now()]; }
}
