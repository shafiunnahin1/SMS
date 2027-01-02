<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D247 OQZ.4: one camera part (photo or short video) of an attempt on the private disk; deleted 30 days after the exam ends
class ExamAttemptRecording extends Model
{
    use BelongsToInstitution;

    public $timestamps = false;
    protected $fillable = ['institution_id', 'exam_attempt_id', 'kind', 'path', 'sequence', 'size_bytes', 'created_at'];
    protected $casts = ['created_at' => 'datetime', 'sequence' => 'integer', 'size_bytes' => 'integer'];

    public function attempt() { return $this->belongsTo(ExamAttempt::class, 'exam_attempt_id'); }
}
