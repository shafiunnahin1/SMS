<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TokenService
{
    /** A Sanctum token with the role's absolute lifetime; keeps at most N tokens per user (the oldest go first) */
    public function issue(User $user, Request $request): string
    {
        // D275 ADF.2: no student or parent sign-in while the admission waits for its fee
        if (app(\App\Services\Admission\AdmissionCompletionService::class)->blocksLogin($user)) {
            throw new \App\Exceptions\BusinessException('admission incomplete', 'admission_incomplete', 403);
        }
        [$abs] = config("auth_policy.tokens.{$user->role}");
        $new = $user->createToken('web', ['*'], now()->addMinutes($abs));
        $new->accessToken->forceFill([
            'device'  => Str::limit((string) $request->userAgent(), 120, ''),
            'ip_hash' => hash('sha256', $request->ip() . config('app.key')),
        ])->save();

        // the newest N web tokens stay; a phone's token (D273 RM.1, `mobile:*`; D383 WIFI.4, `lasting:*`) is never pushed out by a web sign-in
        $web = fn () => $user->tokens()->where('name', 'not like', \App\Services\Mobile\MobileTokenService::PREFIX . '%')->where('name', 'not like', LastingLogin::PREFIX . '%');
        $ids = $web()->orderByDesc('id')->pluck('id');
        $web()->whereIn('id', $ids->slice(config('auth_policy.max_tokens_per_user')))->delete();
        app(\App\Services\Wallet\WelcomeGift::class)->signedIn($user);   // D390 (3) GIFT.3: a new student's opening balance
        return $new->plainTextToken;
    }

    /** $forgetPhones (D365 (3) PUSH.1): the person's phones get no push until they sign in again; not after a lockout, or anybody could stop
     *  another person's push with wrong passwords; for the same reason a lockout leaves the lasting login of a registered phone (D383 (7) WIFI.4) */
    public function revokeAll(User $user, ?int $exceptTokenId = null, bool $forgetPhones = true): void
    {
        if ($forgetPhones) app(\App\Services\Push\PushPhones::class)->forgetAll($user);
        $user->tokens()->when($exceptTokenId, fn ($q) => $q->where('id', '!=', $exceptTokenId))
            ->when(!$forgetPhones, fn ($q) => $q->where('name', 'not like', LastingLogin::PREFIX . '%'))->delete();
    }
}
