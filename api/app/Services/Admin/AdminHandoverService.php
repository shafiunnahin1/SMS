<?php

namespace App\Services\Admin;

use App\Exceptions\BusinessException;
use App\Models\{AuditLog, User};
use App\Rules\PolicyPassword;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Support\Str;

// D287 (4) ADH.1: admin handover. The old admin creates the new admin account (a one-time temporary password, changed at the
// first login), then deactivates - never deletes - their own. Two admins may exist during the handover; the last active admin
// can never be deactivated. Every step is audited (`admin.handover.*`) and the Super Admin sees those rows.
class AdminHandoverService
{
    public function state(User $me): array
    {
        $admins = User::inTenant()->where('role', 'admin')->where('is_active', true)->orderBy('id')->get(['id', 'name', 'phone', 'email', 'must_change_password', 'last_login_at']);
        return [
            'admins' => $admins->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'phone' => $u->phone, 'email' => $u->email,
                'is_me' => $u->id === $me->id, 'first_login_pending' => (bool) $u->must_change_password])->values()->all(),
            'can_step_down' => $admins->count() > 1,
        ];
    }

    /** a new active admin with a temporary password, shown once (never stored in clear or logged) */
    public function createAdmin(User $me, array $data): array
    {
        $phone = isset($data['phone']) ? User::normalisePhone($data['phone']) : null;
        $email = isset($data['email']) ? mb_strtolower(trim($data['email'])) : null;
        if (!$phone && !$email) throw new BusinessException(__('errors.handover_contact_needed'), 'validation_error', 422);
        if ($phone && !preg_match('/^01[3-9]\d{8}$/', $phone)) throw new BusinessException(__('validation.regex', ['attribute' => 'phone']), 'validation_error', 422);
        foreach (['phone' => $phone, 'email' => $email] as $k => $v) {
            if ($v && User::inTenant()->where($k, $v)->exists()) throw new BusinessException(__('errors.contact_taken'), 'contact_taken', 422);
        }
        return DB::transaction(function () use ($me, $data, $phone, $email) {
            $user = User::create(['institution_id' => $me->institution_id, 'name' => $data['name'], 'phone' => $phone, 'email' => $email,
                'password' => Str::random(40), 'role' => 'admin', 'is_active' => true]);
            $password = $this->temporaryPassword($user);
            $user->forceFill(['password' => $password, 'must_change_password' => true])->save();
            AuditLog::record('admin.handover.created', $user, ['by' => $me->id, 'new_admin_id' => $user->id]);
            app(\App\Services\Notifications\OfficeAnnouncer::class)->adminAdded($user);   // D365 PUSH.3
            return ['admin' => ['id' => $user->id, 'name' => $user->name, 'phone' => $user->phone, 'email' => $user->email], 'temporary_password' => $password];
        });
    }

    /** the caller deactivates their own admin account; refused while they are the last active admin */
    public function stepDown(User $me): void
    {
        DB::transaction(function () use ($me) {
            // lock every active admin row so two admins cannot step down at the same moment and leave none
            $active = User::inTenant()->where('role', 'admin')->where('is_active', true)->lockForUpdate()->pluck('id')->all();
            if (!in_array($me->id, $active, true)) throw new BusinessException(__('errors.forbidden'), 'forbidden', 403);
            if (count($active) < 2) throw new BusinessException(__('errors.last_admin'), 'last_admin', 409);
            AuditLog::record('admin.handover.stepped_down', $me, ['by' => $me->id, 'remaining_admins' => count($active) - 1]);
            $me->forceFill(['is_active' => false])->save();   // never deleted; UserObserver signs them out everywhere
        });
    }

    private function temporaryPassword(User $user): string
    {
        for ($try = 0; $try < 10; $try++) {
            $password = Str::password(16, true, true, false, false);
            if (Validator::make(['p' => $password], ['p' => [new PolicyPassword($user)]])->passes()) return $password;
        }
        throw new \RuntimeException('could not generate a policy-compliant temporary password');
    }
}
