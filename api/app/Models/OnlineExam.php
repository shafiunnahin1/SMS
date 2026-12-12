<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D247 OQZ.1: an online exam of the institution's own (not the D65/D66 question-bank quizzes); its marks never go to exams/results
class OnlineExam extends Model
{
    use BelongsToInstitution;

    public $timestamps = false;
    protected $fillable = ['institution_id', 'program_id', 'batch_id', 'subject_id', 'title', 'description', 'duration_minutes', 'total_marks', 'pass_marks',
        'start_time', 'end_time', 'shuffle_questions', 'show_result_instantly', 'status', 'created_by', 'timed_scoring', 'questions_per_page', 'auto_advance',
        'no_back', 'require_fullscreen', 'proctor_mode', 'charged_amount'];
    protected $casts = ['start_time' => 'datetime', 'end_time' => 'datetime', 'created_at' => 'datetime', 'shuffle_questions' => 'boolean', 'show_result_instantly' => 'boolean',
        'timed_scoring' => 'boolean', 'auto_advance' => 'boolean', 'no_back' => 'boolean', 'require_fullscreen' => 'boolean', 'duration_minutes' => 'integer',
        'total_marks' => 'integer', 'pass_marks' => 'integer', 'questions_per_page' => 'integer', 'charged_amount' => 'decimal:2'];

    public function questions() { return $this->hasMany(ExamQuestion::class)->orderBy('id'); }
    public function attempts() { return $this->hasMany(ExamAttempt::class); }
    public function program() { return $this->belongsTo(Program::class); }
    public function batch() { return $this->belongsTo(Batch::class); }
    public function subject() { return $this->belongsTo(Subject::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    /** the students who sit it: active enrollment in the program, or in the one batch */
    public function audience()
    {
        return Student::active()->when($this->batch_id, fn ($q) => $q->inBatch($this->batch_id), fn ($q) => $q->inProgram($this->program_id));
    }
}
