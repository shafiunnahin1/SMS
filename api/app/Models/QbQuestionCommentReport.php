<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D387 (3) QBL.3: one person's report about a comment; it belongs to the reporter's institution and nobody is told who reported
class QbQuestionCommentReport extends Model
{
    use BelongsToInstitution;

    const UPDATED_AT = null;

    protected $fillable = ['institution_id', 'qb_question_comment_id', 'user_id'];
}
