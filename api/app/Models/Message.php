<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

// D374 (3) MSG.1: one message between a parent and a teacher. Never edited or deleted; only is_read changes, when the other side reads it.
class Message extends Model
{
    use BelongsToInstitution;

    const UPDATED_AT = null;

    protected $fillable = ['institution_id', 'from_user_id', 'to_user_id', 'body', 'is_read'];

    protected $casts = ['is_read' => 'boolean'];

    protected static function booted(): void
    {
        static::updating(function (self $m) {
            if (array_diff(array_keys($m->getDirty()), ['is_read'])) throw new \LogicException('A sent message is never changed (D374)');
        });
        static::deleting(fn () => throw new \LogicException('A sent message is never deleted (D374)'));
    }

    public function scopeBetween(Builder $q, int $a, int $b): Builder
    {
        return $q->where(fn ($w) => $w->where(fn ($x) => $x->where('from_user_id', $a)->where('to_user_id', $b))
            ->orWhere(fn ($x) => $x->where('from_user_id', $b)->where('to_user_id', $a)));
    }
}
