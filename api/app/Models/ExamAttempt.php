<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D247 OQZ.1: one student's single attempt. `answers` holds {q: {question id: {a, at, marks?}}, served: {page: time}, max_page}
class ExamAttempt extends Model
{
    use BelongsToInstitution;

    public $timestamps = false;
    protected $fillable = ['institution_id', 'online_exam_id', 'student_id', 'answers', 'score', 'percentage', 'started_at', 'submitted_at', 'time_taken_seconds', 'status', 'proctor_events', 'cancel_reason', 'cancelled_by', 'cancelled_at'];
    protected $casts = ['answers' => 'array', 'proctor_events' => 'array', 'started_at' => 'datetime', 'submitted_at' => 'datetime', 'score' => 'integer', 'time_taken_seconds' => 'integer', 'cancelled_at' => 'datetime'];

    public function exam() { return $this->belongsTo(OnlineExam::class, 'online_exam_id'); }
    public function student() { return $this->belongsTo(Student::class); }
    public function recordings() { return $this->hasMany(ExamAttemptRecording::class); }
}
