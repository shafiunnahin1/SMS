<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SessionBearer;
use App\Http\Requests\Auth\LocaleRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\VerifyOtpRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Auth\GoogleSignInService;
use App\Services\Auth\LastingLogin;
use App\Services\Auth\LoginService;
use App\Services\Auth\OtpService;
use App\Http\Controllers\Push\PushDeviceController;
use App\Services\Auth\TokenService;
use App\Services\Push\PushPhones;
use App\Support\Tenancy;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

// docs/AUTHORIZATION.md "Login Flow", "Login Attempt Lockout", "Two-Factor Authentication"
class LoginController extends Controller
{
    /** Identical for unknown user, wrong password, locked and inactive accounts */
    private static function generic(): array { return ['success' => false, 'error' => 'invalid_credentials', 'message' => __('errors.invalid_credentials')]; }

    public function __construct(private LoginService $login, private OtpService $otp, private TokenService $tokens, private LastingLogin $lasting) {}

    public function login(LoginRequest $request)
    {
        $user = $this->login->attempt($this->login->findUser($request->input('login')), $request->input('password'));
        if (!$user) return response()->json(self::generic(), 401);

        // roles this release does not ship (R1: student) get no token (config/release.php)
        if (!in_array($user->role, config('release.roles', []), true)) {
            return response()->json(['success' => false, 'error' => 'role_not_available', 'message' => __('errors.role_not_available')], 403);
        }

        if ($this->login->needsSecondFactor($user)) {
            [$row, $code] = $this->otp->issue($user, OtpService::LOGIN);
            $text = "আপনার লগইন কোড: {$code} (" . config('auth_policy.otp.minutes') . ' মিনিট)';
            $user->phone ? $this->otp->sms($user->phone, $text) : $this->otp->deliver($user, 'Login code', $text);
            $challenge = Crypt::encryptString(json_encode(['u' => $user->id, 'o' => $row->id, 't' => Tenancy::current()?->id]));
            return response()->json(['success' => true, 'data' => ['two_factor_required' => true, 'challenge' => $challenge]]);
        }

        return $this->tokenResponse($user, $request);
    }

    /** R2.1.1 / D111 (3): POST /auth/google { credential } - the same checks as a password login after Google proves the email */
    public function google(Request $request, GoogleSignInService $google)
    {
        abort_unless($google->enabled(), 404);
        $data = $request->validate(['credential' => 'required|string|max:4096']);
        $user = $google->user($data['credential']);
        if (!$user || !$user->is_active || Tenancy::current()?->status === 'inactive' || ($user->locked_until && now()->lt($user->locked_until))) {
            return response()->json(self::generic(), 401);
        }
        if (!in_array($user->role, config('release.roles', []), true)) {
            return response()->json(['success' => false, 'error' => 'role_not_available', 'message' => __('errors.role_not_available')], 403);
        }
        $user->forceFill(['failed_login_attempts' => 0, 'last_login_at' => now()])->save();
        if ($this->login->needsSecondFactor($user)) {
            [$row, $code] = $this->otp->issue($user, OtpService::LOGIN);
            $text = "আপনার লগইন কোড: {$code} (" . config('auth_policy.otp.minutes') . ' মিনিট)';
            $user->phone ? $this->otp->sms($user->phone, $text) : $this->otp->deliver($user, 'Login code', $text);
            $challenge = Crypt::encryptString(json_encode(['u' => $user->id, 'o' => $row->id, 't' => Tenancy::current()?->id]));
            return response()->json(['success' => true, 'data' => ['two_factor_required' => true, 'challenge' => $challenge]]);
        }
        return $this->tokenResponse($user, $request);
    }

    public function verifyOtp(VerifyOtpRequest $request)
    {
        $fail = response()->json(['success' => false, 'error' => 'invalid_otp', 'message' => __('errors.invalid_otp')], 401);
        try {
            $c = json_decode(Crypt::decryptString($request->input('challenge')), true);
        } catch (DecryptException) {
            return $fail;
        }
        if (!is_array($c) || ($c['t'] ?? null) !== Tenancy::current()?->id) return $fail;   // a challenge works only on the host that issued it

        $user = (Tenancy::current() ? User::inTenant() : User::platform())->find($c['u'] ?? 0);
        if (!$user || !$user->is_active || Tenancy::current()?->status === 'inactive' || ($user->locked_until && now()->lt($user->locked_until))) return $fail;
        if (!$this->otp->consume($user, OtpService::LOGIN, $request->input('otp'), $c['o'] ?? 0)) {
            $this->otp->wrongAttempt($user, (int) ($c['o'] ?? 0));                    // D68 (4): 5 wrong tries void this code
            return $fail;
        }

        return $this->tokenResponse($user, $request);
    }

    public function logout(Request $request)
    {
        // D365 (3) PUSH.1: the phone this session registered gets no more push, also when the app's own DELETE did not arrive
        $phone = $request->hasSession() ? $request->session()->get(PushDeviceController::SESSION_KEY) : null;
        if ($phone && (Tenancy::current() || $request->user()->institution_id === null)) app(PushPhones::class)->forget($request->user(), $phone);
        $request->user()->currentAccessToken()->delete();
        if ($request->hasSession()) $this->lasting->end($request);       // D383 (7) WIFI.4
        if ($request->hasSession()) $request->session()->invalidate();   // D51: the web session ends with its token
        return response()->json(['success' => true, 'message' => __('messages.logged_out')]);
    }

    public function me(Request $request)
    {
        $user = $request->user();
        $institution = Tenancy::current();
        $this->lasting->opened($request, $user);                         // D383 (7) WIFI.4
        return response()->json(['success' => true, 'data' => [
            'user' => self::userData($user, $request),
            'institution' => $institution ? $institution->only(['id', 'name', 'slug', 'institution_type', 'status']) : null,
        ]]);
    }

    public function locale(LocaleRequest $request)
    {
        $request->user()->forceFill(['locale' => $request->input('locale')])->save();
        return response()->json(['success' => true, 'data' => ['locale' => $request->input('locale')]]);
    }

    /** D51: a browser on our own host (Sanctum's stateful request - it has a session) gets an HttpOnly session; the token stays on the
     *  server. Any other client (mobile app, API) gets the Bearer token in the body as before. */
    private function tokenResponse(User $user, Request $request)
    {
        $token = $this->tokens->issue($user, $request);
        $web = $request->hasSession();
        if ($web) {
            $this->lasting->end($request);
            $request->session()->regenerate();                       // no session fixation
            $request->session()->put(SessionBearer::KEY, $token);
            $this->lasting->opened($request, $user);
        }
        return response()->json(['success' => true, 'data' => [
            'token' => $web ? null : $token,
            'token_type' => $web ? 'session' : 'Bearer',
            'user' => self::userData($user, $request),
            'must_change_password' => (bool) $user->must_change_password,
        ]]);
    }

    /** the user, plus (D312 (5) DLG.5) the admin menu pages granted to a teacher / accountant / staff member - their "Admin panel" */
    private static function userData(User $user, Request $request): array
    {
        $grants = Tenancy::current() && in_array($user->role, \App\Support\AdminPages::ROLES, true)
            ? \App\Models\AdminPageGrant::where('user_id', $user->id)->orderBy('page_key')->pluck('access', 'page_key')->all() : [];
        $pages = array_keys($grants);
        // owner 2026-12-13 (SF.2): the institution's upazila / district, so whoever admits (admin, teacher, staff) starts the
        // present address with it; /bootstrap's allow list stays as it is (public-website.md)
        $location = Tenancy::current() && in_array($user->role, ['admin', 'teacher', 'accountant', 'institution_staff'], true)
            ? app(\App\Services\InstitutionSettings::class)->location(Tenancy::current()) : null;
        // D322 ACC.7: a student / parent sees which portal pages the institution set off or view only
        $portal = Tenancy::current() && in_array($user->role, ['student', 'parent'], true) ? \App\Support\PortalPages::settings($user->role) : [];
        if (Tenancy::current() && $user->role === 'teacher' && !\App\Services\Messages\MessageService::isOn()) $portal = ['messages' => 'off'];   // D374 MSG.1: one switch for both sides
        return (new UserResource($user))->resolve($request) + ['admin_pages' => $pages, 'admin_page_access' => (object) $grants, 'institution_location' => $location,
            'portal_pages' => (object) $portal];   // D322 ACC.1: view / edit per page
    }
}
