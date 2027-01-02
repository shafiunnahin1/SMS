<?php

namespace App\Services\Auth;

use App\Http\Middleware\SessionBearer;
use App\Models\{Institution, MobileDevice, User};
use App\Services\Presence\{PresenceBrowser, PresencePhones};
use App\Support\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Laravel\Sanctum\PersonalAccessToken;

// D383 (7) WIFI.4 (amends D26 and D51 for these devices only): the login of a registered phone with the institution's app, and of the approved
// attendance browser of a teacher or staff member, has no idle or absolute limit. The login's own token is renamed `lasting:<device_uuid>`,
// loses its end, and is also kept in an HttpOnly cookie, because the server session itself ends after some days (SessionBearer takes it from
// there). Every request asks whether the device may still have it. It ends on logout, password change, deactivation, revocation and force logout.
class LastingLogin
{
    public const PREFIX = 'lasting:';
    public const COOKIE = 'lasting_login';
    private const LOCKED = ['admin', 'accountant'];   // the app must ask for the fingerprint or PIN of these

    public static function isLasting(?PersonalAccessToken $token): bool
    {
        return $token !== null && str_starts_with((string) $token->name, self::PREFIX);
    }

    /** the token this browser keeps although its session is over, or null; a dead one is taken out of the browser */
    public function fromCookie(Request $request): ?string
    {
        $plain = $request->cookie(self::COOKIE);
        if (!is_string($plain) || $plain === '') return null;
        if (self::isLasting(PersonalAccessToken::findToken($plain))) return $plain;
        $this->forget();
        return null;
    }

    /** the Sanctum callback (AppServiceProvider); may run before the tenant is bound, so the person's institution is bound here */
    public function accept(PersonalAccessToken $token): bool
    {
        $user = $token->tokenable;
        if (!$user || !$user->is_active || !$user->institution_id) return false;
        $seen = $token->last_used_at ?? $token->created_at;
        if ($seen && $seen->lt(now()->subDays((int) config('auth_policy.lasting.days')))) return false;   // no browser keeps the cookie longer
        $i = Tenancy::current();
        if ($i?->id !== $user->institution_id) $i = Institution::find($user->institution_id);
        return $i && Tenancy::as($i, function () use ($user, $token) {
            $device = MobileDevice::where('user_id', $user->id)->where('device_uuid', substr($token->name, strlen(self::PREFIX)))->first();
            return $device && $this->mayLast($user, $device);
        });
    }

    /** the app has just registered the phone it runs on */
    public function phone(Request $request, string $uuid): void
    {
        $user = $request->user();
        $device = MobileDevice::where('user_id', $user->id)->where('device_uuid', $uuid)->phones()->first();
        if ($device) $this->keep($request, $user, $device);
    }

    /** after a sign-in and each time the site opens: is this the person's approved attendance browser? Also gives the cookie a new end. */
    public function opened(Request $request, User $user): void
    {
        if (!Tenancy::current() || $user->institution_id !== Tenancy::current()->id) return;
        $token = $this->current($request);
        if (self::isLasting($token)) {
            $this->remember($request);
            return;
        }
        $secret = PresenceBrowser::secret($request);
        $device = $secret ? MobileDevice::where('user_id', $user->id)->where('platform', MobileDevice::WEB)->where('attendance_key_hash', PresencePhones::hash($secret))->first() : null;
        if ($device) $this->keep($request, $user, $device);
    }

    /** somebody signs in here or leaves: the login kept in this browser before is over */
    public function end(Request $request): void
    {
        $plain = $request->cookie(self::COOKIE);
        if (!is_string($plain) || $plain === '') return;
        $token = PersonalAccessToken::findToken($plain);
        if (self::isLasting($token)) $token->delete();
        $this->forget();
    }

    /** the admin took the device away */
    public static function drop(MobileDevice $device): void
    {
        $device->user?->tokens()->where('name', self::PREFIX . $device->device_uuid)->delete();
    }

    private function mayLast(User $user, MobileDevice $device): bool
    {
        if ($device->isRevoked() || $device->attendance_status === 'revoked') return false;
        if ($device->isBrowser()) return in_array($user->role, ['teacher', 'institution_staff'], true) && $device->attendance_status === 'approved';
        if (in_array($user->role, User::PLATFORM_ROLES, true)) return false;
        return !in_array($user->role, self::LOCKED, true) || version_compare((string) $device->app_version, config('auth_policy.lasting.locks_from'), '>=');
    }

    private function keep(Request $request, User $user, MobileDevice $device): void
    {
        $token = $this->current($request);
        $name = self::PREFIX . $device->device_uuid;
        // only a plain sign-in of this person: never a head office admin's visit to a branch (D250)
        if (!$token || (int) $token->tokenable_id !== (int) $user->id || !in_array($token->name, ['web', $name], true) || !$this->mayLast($user, $device)) return;
        if ($token->name !== $name) {
            $token->forceFill(['name' => $name, 'expires_at' => null])->save();
            $user->tokens()->where('name', $name)->whereKeyNot($token->id)->delete();   // one login per device
        }
        $this->remember($request);
    }

    private function current(Request $request): ?PersonalAccessToken
    {
        $plain = $request->hasSession() ? $request->session()->get(SessionBearer::KEY) : null;   // a Bearer client has no browser to keep it
        return $plain ? PersonalAccessToken::findToken($plain) : null;
    }

    /** this host only, out of reach of scripts */
    private function remember(Request $request): void
    {
        Cookie::queue(Cookie::make(self::COOKIE, $request->session()->get(SessionBearer::KEY), 1440 * (int) config('auth_policy.lasting.days'), '/api', null, config('session.secure') ?? $request->isSecure(), true, false, 'lax'));
    }

    private function forget(): void { Cookie::queue(Cookie::forget(self::COOKIE, '/api')); }
}
