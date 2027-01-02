<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D383 (11), (12) WIFI.6. kind `void`: an entry of that day was cancelled by hand; only a person fills the day again
class StaffAttendanceRequest extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'user_id', 'teacher_id', 'staff_id', 'date', 'kind', 'check_in', 'check_out', 'reason', 'status', 'decided_by', 'decided_at', 'decision_note'];
    protected $casts = ['date' => 'date', 'decided_at' => 'datetime'];

    public function user() { return $this->belongsTo(User::class); }
    public function decider() { return $this->belongsTo(User::class, 'decided_by'); }
    public function scopeAsked($q) { return $q->where('kind', 'request'); }
    public function payeeType(): string { return $this->teacher_id ? 'teacher' : 'staff'; }

    public static function voided(string $type, int $payeeId, string $date): bool
    {
        return static::where('kind', 'void')->where($type . '_id', $payeeId)->whereDate('date', $date)->exists();
    }
}
