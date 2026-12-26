<?php

namespace App\Services\Profile;

use App\Exceptions\BusinessException;
use App\Models\AuditLog;
use App\Models\OtpToken;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Auth\OtpService;
use App\Services\SmsService;
use App\Support\UserAvatar;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

// D287 (3) / D292 PRF.1: a teacher, staff member or the admin edits their own profile. Photo, address, qualification and bio
// save at once; a new phone or email saves only after the OTP sent to the NEW address is entered (the old one gets a notice).
// Designation, salary, joining date and employee ID are never touched here. A teacher also picks which optional fields
// (qualification, bio, phone) the public site may show; name, designation, email and photo follow D292 (3).
class OwnProfileService
{
    public const ROLES = ['admin', 'teacher', 'institution_staff'];
    public const PUBLIC_FIELDS = ['qualification', 'bio', 'phone'];
    public const OTP = 'contact';

    public function __construct(private OtpService $otp) {}

    public function teacherOf(User $user): ?Teacher
    {
        return $user->role === 'teacher' ? Teacher::where('user_id', $user->id)->first() : null;
    }

    public function show(User $user): array
    {
        $teacher = $this->teacherOf($user);
        return [
            'name' => $user->name, 'role' => $user->role, 'phone' => $user->phone, 'email' => $user->email,
            'avatar_url' => UserAvatar::url($user), 'address' => $user->address, 'bio' => $user->bio,
            'qualification' => $teacher ? $teacher->qualification : $user->qualification,
            // admin-only fields: shown, never editable here
            'employee_id' => $teacher?->employee_id, 'designation' => $teacher?->designation,
            'joining_date' => $teacher?->joining_date?->toDateString(),
            'public' => $teacher ? ['listed' => (bool) $teacher->show_public, 'fields' => array_values(array_intersect(self::PUBLIC_FIELDS, $teacher->public_fields ?? []))] : null,
        ];
    }

    public function update(User $user, array $data, ?UploadedFile $avatar): array
    {
        $teacher = $this->teacherOf($user);
        if (array_key_exists('public_fields', $data) && !$teacher) throw $this->forbidden();
        $newPath = null;
        try {
            DB::transaction(function () use ($user, $teacher, $data, $avatar, &$newPath) {
                $changed = [];
                foreach (['address', 'bio'] as $k) if (array_key_exists($k, $data)) { $user->{$k} = $data[$k]; $changed[] = $k; }
                if (array_key_exists('qualification', $data)) {
                    if ($teacher) $teacher->qualification = $data['qualification']; else $user->qualification = $data['qualification'];
                    $changed[] = 'qualification';
                }
                if ($teacher && array_key_exists('public_fields', $data)) {
                    $teacher->public_fields = array_values(array_intersect(self::PUBLIC_FIELDS, $data['public_fields'] ?? []));
                    $changed[] = 'public_fields';
                }
                if ($avatar) {
                    $oldPath = $user->avatar;
                    $newPath = UserAvatar::store($user, $avatar);
                    $user->avatar = $newPath;
                    DB::afterCommit(fn () => UserAvatar::deleteOwned($user, $oldPath));
                    $changed[] = 'photo';
                }
                $user->save();
                $teacher?->save();
                // field names only - never the values (G9)
                if ($changed) AuditLog::record('profile.updated', $user, ['fields' => $changed]);
            });
        } catch (\Throwable $e) {
            if ($newPath) UserAvatar::deleteOwned($user, $newPath);
            throw $e;
        }
        return $this->show($user->refresh());
    }

    /** Send an OTP to the new phone or email. The phone SMS uses the institution's credit (D292 (2)); no credit -> 402 */
    public function requestContact(User $user, string $kind, string $value): array
    {
        $value = $kind === 'phone' ? (string) User::normalisePhone($value) : mb_strtolower(trim($value));
        if ($kind === 'phone' && !preg_match('/^01[3-9]\d{8}$/', $value)) throw new BusinessException(__('validation.regex', ['attribute' => 'phone']), 'validation_error', 422);
        if ($value === (string) $user->{$kind}) throw new BusinessException(__('errors.contact_same'), 'contact_same', 422);
        $taken = User::where('institution_id', $user->institution_id)->where($kind, $value)->whereKeyNot($user->id)->exists();
        if ($taken) throw new BusinessException(__('errors.contact_taken'), 'contact_taken', 422);

        [$row, $code] = $this->otp->issue($user, self::OTP, false, $kind . ':' . $value);
        $text = __('messages.contact_otp', ['code' => $code, 'minutes' => config('auth_policy.otp.minutes')]);
        try {
            if ($kind === 'phone') app(SmsService::class)->send($value, $text, $user->id, true);
            else Mail::raw($text, fn ($m) => $m->to($value)->subject(__('messages.contact_otp_subject')));
        } catch (\Throwable $e) {
            $row->forceFill(['used_at' => now()])->save();   // an unsent code never stays usable
            throw $e;
        }
        return ['kind' => $kind, 'sent_to' => $this->mask($kind, $value), 'minutes' => (int) config('auth_policy.otp.minutes')];
    }

    /** Apply the pending phone / email once its OTP matches; the old address gets a notice. Changing a login identifier
     *  signs the user out everywhere (UserObserver), so they sign in again with the new one. */
    public function confirmContact(User $user, string $code): array
    {
        $row = OtpToken::where('user_id', $user->id)->where('purpose', self::OTP)->whereNull('used_at')
            ->where('expires_at', '>', now())->latest('id')->first();
        if (!$row || !$this->otp->consume($user, self::OTP, $code, $row->id)) {
            if ($row) $this->otp->wrongAttempt($user, $row->id);
            throw new BusinessException(__('errors.invalid_otp'), 'invalid_otp', 422);
        }
        [$kind, $value] = explode(':', (string) $row->target, 2);
        if (!in_array($kind, ['phone', 'email'], true)) throw new BusinessException(__('errors.invalid_otp'), 'invalid_otp', 422);
        if (User::where('institution_id', $user->institution_id)->where($kind, $value)->whereKeyNot($user->id)->exists()) {
            throw new BusinessException(__('errors.contact_taken'), 'contact_taken', 422);
        }
        $old = $user->{$kind};
        AuditLog::record('profile.contact_changed', $user, ['field' => $kind]);
        $user->forceFill([$kind => $value])->save();
        app(\App\Services\Notifications\OfficeAnnouncer::class)->account($user, $kind);   // D365 PUSH.3
        $this->notifyOld($kind, $old);
        return ['kind' => $kind, 'signed_out' => true];
    }

    private function notifyOld(string $kind, ?string $old): void
    {
        if (!$old) return;
        $text = __('messages.contact_changed_notice', ['what' => __('messages.contact_' . $kind)]);
        try {
            if ($kind === 'phone') app(SmsService::class)->send($old, $text, null, true);
            else Mail::raw($text, fn ($m) => $m->to($old)->subject(__('messages.contact_changed_subject')));
        } catch (\Throwable) {
            // the change stands; a notice that cannot be sent (no SMS credit, mail down) is not a reason to undo it
        }
    }

    private function mask(string $kind, string $v): string
    {
        if ($kind === 'phone') return substr($v, 0, 3) . '******' . substr($v, -2);
        [$name, $domain] = array_pad(explode('@', $v, 2), 2, '');
        return mb_substr($name, 0, 1) . '***@' . $domain;
    }

    private function forbidden(): BusinessException
    {
        return new BusinessException(__('errors.forbidden'), 'forbidden', 403);
    }
}
