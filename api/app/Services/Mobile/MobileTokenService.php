<?php

namespace App\Services\Mobile;

use App\Models\AuditLog;
use App\Models\MobileDevice;
use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

// D273 RM.1 (mobile-app.md section 3): one Sanctum token per phone, named `mobile:<device_uuid>`.
// - works only on /api/mobile/* (a phone token never opens the web API, a web token never opens the mobile API);
// - expires after config('auth_policy.mobile.idle_days') days without use, renewed by every use, no absolute lifetime (D273 (3));
// - ends at once on logout, revocation, lockout or deactivation (UserObserver deletes every token).
class MobileTokenService
{
    public const PREFIX = 'mobile:';
    public const REVOKED_FLAG = 'mobile.device_revoked';   // set while authenticating, read by the 401 renderer (bootstrap/app.php)

    public static function isMobile(?PersonalAccessToken $token): bool
    {
        return $token !== null && str_starts_with((string) $token->name, self::PREFIX);
    }

    public static function uuidOf(PersonalAccessToken $token): string
    {
        return substr((string) $token->name, strlen(self::PREFIX));
    }

    /** Registers (or refreshes) the phone and returns [device, plain-text token]. A revoked phone is refused: null. */
    public function issue(User $user, Request $request, array $data): ?array
    {
        $device = MobileDevice::where('user_id', $user->id)->where('device_uuid', $data['device_uuid'])->first();
        if ($device?->isRevoked()) return null;
        // D275 ADF.2: no student or parent sign-in while the admission waits for its fee
        if (app(\App\Services\Admission\AdmissionCompletionService::class)->blocksLogin($user)) {
            throw new \App\Exceptions\BusinessException('admission incomplete', 'admission_incomplete', 403);
        }

        $device ??= new MobileDevice(['user_id' => $user->id, 'device_uuid' => $data['device_uuid']]);
        $device->forceFill(['platform' => $data['platform'] ?? 'android', 'app_version' => $data['app_version'], 'last_seen_at' => now()])->save();

        $name = self::PREFIX . $device->device_uuid;
        $user->tokens()->where('name', $name)->delete();          // a new sign-in on the same phone replaces its old token
        $new = $user->createToken($name, ['*']);                   // no expires_at: the idle rule below decides
        $new->accessToken->forceFill(['ip_hash' => hash('sha256', $request->ip() . config('app.key'))])->save();
        app(\App\Services\Wallet\WelcomeGift::class)->signedIn($user);   // D390 (3) GIFT.3: a new student's opening balance
        return [$device, $new->plainTextToken];
    }

    /**
     * The Sanctum callback for a phone token (AppServiceProvider). Called for every request that carries one,
     * also when Sanctum already found it expired, so a revoked phone can be told so (401 device_revoked).
     */
    public function accept(PersonalAccessToken $token, bool $isValid): bool
    {
        if (!request()->is('api/mobile/*')) return false;
        $user = $token->tokenable;
        if (!$user || !$user->is_active) return false;
        // tenant-scoped (fail-closed): on another institution's host the phone is simply not found (then tenant.user also refuses)
        $device = MobileDevice::where('user_id', $user->id)->where('device_uuid', self::uuidOf($token))->first();
        if (!$device) return false;
        if ($device->isRevoked()) {
            app()->instance(self::REVOKED_FLAG, true);
            return false;
        }
        if (!$isValid) return false;
        $lastSeen = $token->last_used_at ?? $token->created_at;
        return !($lastSeen && $lastSeen->lt(now()->subDays((int) config('auth_policy.mobile.idle_days'))));
    }

    /** Revocation keeps the row (D273 / mobile-app.md section 16) and ends the phone's token at once. */
    public function revoke(MobileDevice $device, User $by): void
    {
        $device->forceFill(['revoked_at' => now(), 'revoked_by' => $by->id, 'push_token' => null, 'push_token_updated_at' => now()])->save();
        // expired, not deleted: the next request from that phone is still recognised and answered 401 device_revoked
        PersonalAccessToken::where('tokenable_type', $device->user->getMorphClass())->where('tokenable_id', $device->user_id)
            ->where('name', self::PREFIX . $device->device_uuid)->update(['expires_at' => now()]);
        AuditLog::record('mobile_device.revoked', $device, ['user_id' => $device->user_id, 'self' => (int) $by->id === (int) $device->user_id]);
    }
}
