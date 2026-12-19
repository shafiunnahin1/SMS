<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D297 (1): one class inside an exam group (once per group)
class ExamGroupProgram extends Model
{
    use BelongsToInstitution;

    public $timestamps = false;
    protected $fillable = ['institution_id', 'exam_group_id', 'program_id'];
}
