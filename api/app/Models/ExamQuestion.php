<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D247 OQZ.1: one question of an online exam; with timed scoring `marks` is the highest and `min_marks` the lowest
class ExamQuestion extends Model
{
    use BelongsToInstitution;

    public $timestamps = false;
    protected $fillable = ['institution_id', 'online_exam_id', 'question', 'type', 'options', 'correct_answer', 'marks', 'explanation', 'min_marks', 'time_limit_seconds'];
    protected $casts = ['options' => 'array', 'marks' => 'integer', 'min_marks' => 'integer', 'time_limit_seconds' => 'integer'];

    public function exam() { return $this->belongsTo(OnlineExam::class, 'online_exam_id'); }
}
