<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D249 ADV.1: card UID / device user-ID / QR value -> student, teacher or staff member. Never a fingerprint or face template (D35).
class PersonCredential extends Model
{
    use BelongsToInstitution;

    public const UPDATED_AT = null;
    public const TYPES = ['student', 'teacher', 'staff'];
    public const KINDS = ['rfid', 'device_user', 'qr'];
    protected $fillable = ['institution_id', 'person_type', 'person_id', 'kind', 'value', 'is_active'];
    protected $casts = ['person_id' => 'integer', 'is_active' => 'boolean'];
}
