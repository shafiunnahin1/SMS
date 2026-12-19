<?php

namespace App\Services\Auth;

use App\Models\OtpToken;
use App\Models\User;
use App\Services\Sms\SmsGateway;
use App\Services\SmsService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

// One-time secrets in otp_tokens, stored only as sha256(purpose|secret|app key): a code issued for one purpose
// (2FA login, password reset) can never be used for the other, and a database leak reveals no usable code.
class OtpService
{
    public const LOGIN = 'login';
    public const RESET = 'reset';

    /** Issue a numeric code (SMS) or a long link token (email); earlier unused secrets of the user stop working */
    public function issue(User $user, string $purpose, bool $longToken = false, ?string $target = null): array
    {
        OtpToken::where('user_id', $user->id)->whereNull('used_at')->update(['used_at' => now()]);

        $secret = $longToken ? Str::random(40) : $this->numericCode();
        $minutes = $longToken ? config('auth_policy.reset_link_minutes') : config('auth_policy.otp.minutes');
        $row = OtpToken::create(['user_id' => $user->id, 'otp' => $this->hash($purpose, $secret), 'expires_at' => now()->addMinutes($minutes)]
            + ($target !== null ? ['purpose' => $purpose, 'target' => $target] : []));   // D292 PRF.1

        return [$row, $secret];
    }

    /** The matching unused, unexpired secret of this user for this purpose. Null when anything is off. */
    public function find(User $user, string $purpose, string $secret, ?int $rowId = null): ?OtpToken
    {
        return OtpToken::where('user_id', $user->id)->whereNull('used_at')->where('expires_at', '>', now())
            ->when($rowId, fn ($q) => $q->whereKey($rowId))
            ->where('otp', $this->hash($purpose, $secret))->first();
    }

    public const MAX_WRONG = 5;

    /** D68 (4): a wrong code counts against that one code; at MAX_WRONG it is voided (a new login sends a new code) */
    public function wrongAttempt(User $user, int $rowId): void
    {
        if ($rowId <= 0) return;
        $n = \Illuminate\Support\Facades\Cache::increment("otp_wrong:{$rowId}");
        \Illuminate\Support\Facades\Cache::put("otp_wrong:{$rowId}", $n, now()->addMinutes(config('auth_policy.otp.minutes') + 1));
        if ($n >= self::MAX_WRONG) OtpToken::where('user_id', $user->id)->whereKey($rowId)->whereNull('used_at')->update(['used_at' => now()]);
    }

    /** find() and mark it used, so it works exactly once */
    public function consume(User $user, string $purpose, string $secret, ?int $rowId = null): ?OtpToken
    {
        $row = $this->find($user, $purpose, $secret, $rowId);
        $row?->forceFill(['used_at' => now()])->save();
        return $row;
    }

    /** Send through the user's channel: email when it has one, otherwise SMS to the phone */
    public function deliver(User $user, string $subject, string $text): void
    {
        if ($user->email) {
            Mail::raw($text, fn ($m) => $m->to($user->email)->subject($subject));
            return;
        }
        $this->sms((string) $user->phone, $text);
    }

    public function sms(string $phone, string $text): void
    {
        // A real gateway (SMS_DRIVER bulksmsbd / ssl_wireless) sends the code through the platform's universal route (the Super
        // Admin's key and sender): a sign-in code is the platform's message, never charged to an institution's wallet. With the
        // log driver only local/testing may "send", into the log (G17); anywhere else the code would be lost, so it stops.
        if (config('services.sms.driver', 'log') !== 'log') {
            $route = app(SmsService::class)->universalRoute();
            if (!app(SmsGateway::class)->send($phone, $text, $route['sid'], $route['key'])) throw new \RuntimeException('SMS gateway refused the code');
            return;
        }
        if (!app()->environment('local', 'testing')) throw new \RuntimeException('SMS gateway not configured');
        Log::info('[dev sms] to ' . substr($phone, 0, 3) . '******' . substr($phone, -2) . ': ' . $text);
    }

    private function numericCode(): string
    {
        $len = config('auth_policy.otp.length');
        return str_pad((string) random_int(0, 10 ** $len - 1), $len, '0', STR_PAD_LEFT);
    }

    private function hash(string $purpose, string $secret): string
    {
        return hash('sha256', $purpose . '|' . $secret . '|' . config('app.key'));
    }

    /** Same cost whether or not a user exists (login timing) */
    public static function dummyHash(): string
    {
        static $h; return $h ??= Hash::make('timing-equaliser');
    }
}
