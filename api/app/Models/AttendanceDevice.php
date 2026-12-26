<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D249 ADV.1: a punch device. The secret is encrypted at rest, hidden from every array / JSON form and shown only once (create, rotate).
class AttendanceDevice extends Model
{
    use BelongsToInstitution;

    public const UPDATED_AT = null;
    protected $fillable = ['institution_id', 'name', 'kind', 'location', 'key_id', 'secret', 'utc_offset_minutes', 'status', 'last_seen_at'];
    protected $hidden = ['secret'];
    protected $casts = ['secret' => 'encrypted', 'utc_offset_minutes' => 'integer', 'last_seen_at' => 'datetime'];

    public function punches() { return $this->hasMany(DevicePunch::class, 'device_id'); }
}
