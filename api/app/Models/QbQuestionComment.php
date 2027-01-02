<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D387 (3) QBL.3: a comment (or a reply, one level) on a question. It belongs to its writer's institution; other institutions read it only
// through App\Services\Learner\QuestionComments. No writer and no text = taken away, kept only because others replied to it.
class QbQuestionComment extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'user_id', 'qb_question_id', 'parent_id', 'author_role', 'qb_class_level_id', 'body', 'hidden_at', 'hidden_by', 'cleared_reports'];
    protected $casts = ['hidden_at' => 'datetime', 'cleared_reports' => 'integer'];

    public function user() { return $this->belongsTo(User::class); }
}
