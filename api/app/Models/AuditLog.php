<?php

namespace App\Models;

use App\Traits\BelongsToOptionalInstitution;
use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    use BelongsToOptionalInstitution;

    const UPDATED_AT = null;

    protected $fillable = [
        'institution_id',
        'user_id',
        'action',
        'model',
        'model_id',
        'old_data',
        'new_data',
        'ip_address',
    ];

    protected $casts = [
        'old_data' => 'array',
        'new_data' => 'array',
    ];

    public function user() { return $this->belongsTo(User::class); }

    protected static function booted(): void
    {
        // D250 MB.2: whatever is logged while a head office admin works in a branch is marked with the head office and the person
        static::creating(function (AuditLog $log) {
            if (!app()->bound('branch.actor')) return;
            $log->new_data = (is_array($log->new_data) ? $log->new_data : []) + ['by_head_office' => app('branch.actor')];
        });
        // D365 PUSH.3: a changed settings page is told to the admins
        static::created(function (AuditLog $log) {
            app(\App\Services\Notifications\LedgerAnnouncer::class)->setting($log);
            app(\App\Services\Notifications\CentralAnnouncer::class)->audited($log);   // BELL.3: the platform's own people
        });
    }

    /** Actor = the logged-in user, else the given actor (a queued job's starter, FIX.1), or the subject itself for system actions (lockout); the row belongs to the subject's institution */
    public static function record(string $action, Model $subject, array $data = [], ?int $actorId = null): self
    {
        $institutionId = $subject instanceof Institution ? $subject->id : ($subject->institution_id ?? null);
        return static::create([
            'institution_id' => $institutionId,
            'user_id'        => auth()->id() ?? $actorId ?? ($subject instanceof User ? $subject->id : null),
            'action'         => $action,
            'model'          => class_basename($subject),
            'model_id'       => $subject->getKey(),
            'new_data'       => $data ?: null,
            'ip_address'     => request()?->ip(),
        ]);
    }
}
