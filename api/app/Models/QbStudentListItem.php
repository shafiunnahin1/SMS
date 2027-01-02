<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D387 QBL.1: a question kept in a list; it never opens the answer
class QbStudentListItem extends Model
{
    use BelongsToInstitution;

    const UPDATED_AT = null;

    protected $fillable = ['institution_id', 'qb_student_list_id', 'qb_question_id'];
}
