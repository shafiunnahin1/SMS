<?php

namespace App\Services\Push;

use App\Jobs\SendPlatformPushJob;
use App\Models\{PlatformPushDevice, User};
use Illuminate\Support\Facades\DB;

// D378 (5) WPUSH.3: push to the browsers of the platform's own people, for the bell messages they get on the central host (BELL.3). No
// institution, so no institution switch: the person's own choice and Firebase on the server decide. The texts are fixed ones
// (lang/*/push_platform.php), without a name, an amount or an institution. Nothing here returns or logs a token (D38).
class PlatformPush
{
    /** the bell messages of CentralAnnouncer and SupportService; any other type gets no push */
    public const EVENTS = ['qb_reviewed', 'qb_waiting', 'qb_withdrawal', 'qb_withdrawal_new', 'qb_rates', 'qb_account',
        'institution_new', 'admin_changed', 'wallet_request', 'payment_review', 'support_new', 'support_urgent'];

    public function __construct(private FcmClient $fcm) {}

    public function wants(User $u): bool { return (bool) (($u->notification_preferences ?? [])['push'] ?? true); }

    public function allows(User $u, string $type): bool
    {
        return in_array($type, self::EVENTS, true) && $u->is_active && $u->institution_id === null && in_array($u->role, User::PLATFORM_ROLES, true)
            && $this->wants($u) && $this->fcm->configured();
    }

    /** a bell row was written for this person */
    public function tell(User $u, string $type, string $notificationId): void
    {
        if ($this->allows($u, $type) && $this->browsers($u)->exists()) SendPlatformPushJob::dispatch($u->id, $type, $notificationId)->afterCommit();
    }

    /** the browsers that take a message now */
    public function browsers(User $u) { return PlatformPushDevice::where('user_id', $u->id)->whereNull('revoked_at')->whereNotNull('push_token'); }

    /** the same rules as a phone's (PushPhones::register); false = this browser was revoked */
    public function register(User $u, array $data): bool
    {
        $browser = PlatformPushDevice::firstOrCreate(['user_id' => $u->id, 'device_uuid' => $data['device_uuid']], ['app_version' => $data['app_version'], 'last_seen_at' => now()]);
        if ($browser->revoked_at) return false;
        $token = $data['push_token'] ?? null;
        DB::transaction(function () use ($browser, $data, $token) {
            if ($token) PlatformPushDevice::where('push_token', $token)->where('id', '!=', $browser->id)->update(self::none());   // the earlier person on this browser
            if ($browser->push_token !== $token) $browser->forceFill(['push_token' => $token, 'push_token_updated_at' => now()]);
            $browser->forceFill(['app_version' => $data['app_version'], 'last_seen_at' => now()])->save();
        });
        return true;
    }

    /** one browser of this person, or all of them */
    public function forget(User $u, ?string $deviceUuid = null): void
    {
        $this->browsers($u)->when($deviceUuid, fn ($q) => $q->where('device_uuid', $deviceUuid))->update(self::none());
    }

    public function forgetIdle(int $days): int
    {
        return PlatformPushDevice::whereNotNull('push_token')->where('last_seen_at', '<', now()->subDays($days))->update(self::none());
    }

    public static function none(): array { return ['push_token' => null, 'push_token_updated_at' => now()]; }
}
