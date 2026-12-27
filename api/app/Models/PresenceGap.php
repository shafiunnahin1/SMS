<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D383 WIFI.1: a time away in the middle of a day, or a time the network was down. A row is never changed: a decision or a corrected kind is a new row that supersedes it.
class PresenceGap extends Model
{
    use BelongsToInstitution;

    public const UPDATED_AT = null;
    protected $fillable = ['institution_id', 'user_id', 'date', 'out_at', 'in_at', 'kind', 'reason', 'status', 'decided_by', 'decided_at', 'decision_note', 'supersedes_id'];
    protected $casts = ['date' => 'date', 'out_at' => 'datetime', 'in_at' => 'datetime', 'decided_at' => 'datetime'];

    public function user() { return $this->belongsTo(User::class); }

    /** the rows that hold: not superseded by a later one */
    public function scopeCurrent($q)
    {
        return $q->whereNotIn('id', static::query()->whereNotNull('supersedes_id')->select('supersedes_id'));
    }
}
