<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D387 QBL.1: a question this student has marked read - it belongs to the question, so every list shows it
class QbQuestionRead extends Model
{
    use BelongsToInstitution;

    const UPDATED_AT = null;

    protected $fillable = ['institution_id', 'student_user_id', 'qb_question_id'];
}
