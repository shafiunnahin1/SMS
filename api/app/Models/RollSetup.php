<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D300 (5) AY.3: exam groups of the previous year with a percentage each; the merit of the whole class gives the rolls
class RollSetup extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'academic_year_id', 'program_id', 'weights', 'applied_at', 'updated_by', 'absent_rule', 'tie_rule', 'locked_at', 'locked_by', 'result_sheet_id', 'academic_group_id'];   // D317; D345 result_sheet_id; D351 academic_group_id

    /** D351 RPG.1: group_key = the group or 0 (the whole class), so one setup per class + group + year */
    protected static function booted(): void
    {
        static::saving(fn (self $s) => $s->group_key = (int) ($s->academic_group_id ?? 0));
    }

    protected $casts = ['weights' => 'array', 'applied_at' => 'datetime', 'locked_at' => 'datetime'];
}
