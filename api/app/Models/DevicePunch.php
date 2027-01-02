<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D249 ADV.1: one punch as the device sent it, `punched_at` in UTC; processed by ADV.2
class DevicePunch extends Model
{
    use BelongsToInstitution;

    public $timestamps = false;
    protected $fillable = ['institution_id', 'device_id', 'credential_value', 'punched_at', 'direction', 'raw', 'status', 'person_type', 'person_id', 'processed_at'];
    protected $casts = ['raw' => 'array', 'punched_at' => 'datetime', 'processed_at' => 'datetime', 'person_id' => 'integer'];

    public function device() { return $this->belongsTo(AttendanceDevice::class, 'device_id'); }
}
