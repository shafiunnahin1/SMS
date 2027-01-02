<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class AcademicYear extends Model
{
    use BelongsToInstitution;

    const UPDATED_AT = null;

    protected $fillable = [
        'institution_id',
        'name',
        'start_date',
        'end_date',
        'is_current',
        'needs_move_confirm',   // D399 YR.1
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'is_current' => 'boolean',
        'needs_move_confirm' => 'boolean',
    ];
}
