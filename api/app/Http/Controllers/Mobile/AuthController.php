<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mobile\MobileLoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Auth\LoginService;
use App\Services\Mobile\MobileTokenService;
use Illuminate\Http\Request;

// D273 RM.1 (mobile-app.md sections 1, 3, 16): sign-in and sign-out on the institution's own host. The same password and lockout
// rules as the web (LoginService); the answer for unknown user, wrong password, locked and inactive accounts is identical.
class AuthController extends Controller
{
    public function __construct(private LoginService $login, private MobileTokenService $tokens) {}

    public function login(MobileLoginRequest $request)
    {
        $user = $this->login->attempt($this->login->findUser($request->input('login')), $request->input('password'));
        if (!$user) {
            return response()->json(['success' => false, 'error' => 'invalid_credentials', 'message' => __('errors.invalid_credentials')], 401);
        }
        if (!in_array($user->role, config('release.roles', []), true)) {
            return response()->json(['success' => false, 'error' => 'role_not_available', 'message' => __('errors.role_not_available')], 403);
        }
        // web-only roles (section 1); D390 TCH.1: the app has no pages for a self-registered teacher, and its lists would show the others
        if (in_array($user->role, User::PLATFORM_ROLES, true) || \App\Support\Tenancy::current()?->institution_type === 'teachers') {
            return response()->json(['success' => false, 'error' => 'role_not_available_on_mobile', 'message' => __('errors.role_not_available_on_mobile')], 403);
        }
        // DECISIONS 2026-12-10 (RM.1): the spec has no mobile second-factor step yet, so a 2FA account is not given a phone token
        if ($this->login->needsSecondFactor($user)) {
            return response()->json(['success' => false, 'error' => 'two_factor_web_only', 'message' => __('errors.two_factor_web_only')], 403);
        }

        $issued = $this->tokens->issue($user, $request, $request->validated());
        if (!$issued) {   // this phone was revoked: the app wipes its data and starts again with a new device_uuid
            return response()->json(['success' => false, 'error' => 'device_revoked', 'message' => __('errors.device_revoked')], 401);
        }
        [$device, $token] = $issued;
        return response()->json(['success' => true, 'data' => [
            'token' => $token,
            'token_type' => 'Bearer',
            'mobile_device_id' => $device->id,
            'user' => new UserResource($user),
            'must_change_password' => (bool) $user->must_change_password,
        ]]);
    }

    /** POST /auth/logout - ends this phone's token and forgets its push token; the phone row stays (not revoked) */
    public function logout(Request $request)
    {
        $device = app('mobile.device');
        $device->forceFill(['push_token' => null, 'push_token_updated_at' => now()])->save();
        $request->user()->currentAccessToken()->delete();
        return response()->json(['success' => true, 'message' => __('messages.logged_out')]);
    }
}
