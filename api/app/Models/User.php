<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

// NO global scope: a Super Admin row has institution_id NULL. Reads must say which users they want (inTenant / platform),
// and inTenant() fails closed without a bound tenant. Never User::where('email', …) alone (docs/templates/laravel-core-files.md).
class User extends Authenticatable
{
    /** D206 TDM.2: true while a teacher acts as department staff in this request (the role is changed in memory only) */
    public bool $departmentMode = false;

    /** D312 DLG.3: set while a granted teacher / accountant / staff member works in the admin panel (role admin in memory only) */
    public bool $adminPanel = false;

    /** D250 MB.2: set while a head office admin works in a branch (institution_id is the branch's in memory only) */
    public ?int $headOfficeId = null;

    protected static function booted(): void
    {
        // D206 TDM.2: the department-mode role is never written - whatever else is saved, the stored role stays the teacher's
        static::saving(function (User $u) {
            if ($u->departmentMode && $u->isDirty('role')) $u->role = $u->getOriginal('role');
            if ($u->adminPanel && $u->isDirty('role')) $u->role = $u->getOriginal('role');   // D312 DLG.3
            // D250 MB.2: the head office person's own row is never written from a branch
            if ($u->headOfficeId !== null) throw new \App\Exceptions\BusinessException(__('errors.branch_session_own_record'), 'branch_session_own_record', 403);
            // D381 (3): any other new password (the student's own change, a reset, an erased account) empties the kept one
            if ($u->exists && $u->isDirty('password') && !$u->isDirty('issued_password')) $u->issued_password = null;
        });
    }

    use HasApiTokens, Notifiable, SoftDeletes;

    const UPDATED_AT = null;

    /** Accounts with institution_id NULL that work on the central host only: the Super Admin and (D65, QB.2) the question-bank writers */
    public const PLATFORM_ROLES = ['super_admin', 'content_writer', 'content_moderator'];

    protected $fillable = [
        'institution_id',
        'name',
        'email',
        'phone',
        'username',
        'password',
        'role',
        'avatar',
        'is_active',
        'locale',
        'fcm_token',
        'must_change_password',
        'notification_preferences',
        'two_factor_enabled',
        'whatsapp_number',
        'whatsapp_enabled',
        'name_alt',
        'ui_preferences',
        'address', 'qualification', 'bio',   // D292 PRF.1
    ];   // NOT failed_login_attempts / locked_until / last_login_at - written only by the login flow

    protected $hidden = [
        'password',
        'issued_password',
        'fcm_token',
    ];

    protected $casts = [
        'password' => 'hashed',
        'issued_password' => 'encrypted',   // D381 STPW.1: the password the system made for a student, while the student has not changed it
        'is_active' => 'boolean',
        'last_login_at' => 'datetime',
        'locked_until' => 'datetime',
        'must_change_password' => 'boolean',
        'notification_preferences' => 'array',
        'two_factor_enabled' => 'boolean',
        'whatsapp_enabled' => 'boolean',
        'ui_preferences' => 'array',
    ];

    public function institution() { return $this->belongsTo(Institution::class); }

    /** Bangladeshi mobile numbers are always stored as 01XXXXXXXXX (+880…/880…/01… all match the same user) */
    protected function phone(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(set: fn (?string $v) => self::normalisePhone($v));
    }

    public static function normalisePhone(?string $v): ?string
    {
        if ($v === null || trim($v) === '') return null;
        $digits = preg_replace('/\D/', '', $v);
        return preg_match('/^(88)?01[3-9]\d{8}$/', $digits) ? substr($digits, -11) : trim($v);
    }

    /** Staff/students/parents of the CURRENT institution */
    public function scopeInTenant(Builder $q): Builder
    {
        $t = \App\Support\Tenancy::current() ?? throw new \App\Exceptions\TenantNotBoundException(self::class);
        return $q->where('users.institution_id', $t->id);
    }

    /** Platform accounts: the Super Admin and the question-bank writers / moderators (D65) */
    public function scopePlatform(Builder $q): Builder
    {
        return $q->whereNull('users.institution_id')->whereIn('users.role', self::PLATFORM_ROLES);
    }
}
