<?php

namespace App\Services\Auth;

use App\Models\{LearnerProfile, OtpToken, Student, User};
use App\Support\Tenancy;
use Illuminate\Support\Facades\{DB, Log};

// D381 (6) STPW.2: "forgot password" with a student ID. The code goes to the guardian's phone on the student's record, by the platform's
// SMS route (no institution's wallet). At most DAILY codes a day for one student; OtpService::MAX_WRONG wrong tries end a code.
class StudentResetService
{
    public const DAILY = 5;
    private const TARGET = 'guardian';   // marks the code's row; the number itself is not kept there

    public function __construct(private OtpService $otp) {}

    /** an institution's student who typed the student ID; a self-registered student (D165) resets with the own phone as before */
    public function applies(?User $user, string $login): bool
    {
        return $user && $user->role === 'student' && $user->username !== null && mb_strtolower(trim($login)) === mb_strtolower($user->username)
            && !LearnerProfile::where('user_id', $user->id)->exists();
    }

    /** After the answer has left, so neither its text nor its time tells whether the ID exists or a code went out */
    public function sendLater(User $user): void
    {
        $institution = Tenancy::current();
        defer(fn () => Tenancy::as($institution, fn () => $this->send($user)));
    }

    private function send(User $user): void
    {
        $student = Student::where('user_id', $user->id)->first();
        $phone = User::normalisePhone($student?->guardian_phone);
        if (!$phone || !preg_match('/^01[3-9]\d{8}$/', $phone)) return;   // no guardian's phone: the student goes to the institution

        [$row, $code] = DB::transaction(function () use ($user) {
            User::whereKey($user->id)->lockForUpdate()->first();   // two requests at once count one after the other
            $today = OtpToken::where('user_id', $user->id)->where('purpose', OtpService::RESET)->where('created_at', '>=', today())->count();
            return $today >= self::DAILY ? [null, null] : $this->otp->issue($user, OtpService::RESET, false, self::TARGET);
        });
        if (!$row) return;
        $locale = app(\App\Services\SmsService::class)->localeFor(null, Tenancy::current());   // I18N.md section 7: the institution's SMS language
        try {
            $this->otp->sms($phone, __('messages.student_reset_code', ['id' => $student->student_id, 'code' => $code, 'minutes' => config('auth_policy.otp.minutes')], $locale));
        } catch (\Throwable $e) {
            $row->forceFill(['used_at' => now()])->save();   // an unsent code never stays usable
            Log::error('student reset code not sent', ['user_id' => $user->id, 'error' => $e::class]);   // no phone, no name (G9)
        }
    }

    /** a wrong code counts against the code that is open now */
    public function wrong(User $user): void
    {
        $this->otp->wrongAttempt($user, (int) OtpToken::where('user_id', $user->id)->where('purpose', OtpService::RESET)->whereNull('used_at')->latest('id')->value('id'));
    }
}
