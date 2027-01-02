<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D244 CPD.1: one teacher in a programme (planned / completed / cancelled), or the teacher's own outside training (program_id empty =
// self-reported); the certificate is on the private disk; never deleted - a wrong entry is cancelled
class TeacherTraining extends Model
{
    use BelongsToInstitution;

    public $timestamps = false;
    protected $fillable = ['institution_id', 'teacher_id', 'program_id', 'title', 'type', 'completed_date', 'duration_hours', 'certificate_path', 'status', 'notes'];
    protected $casts = ['completed_date' => 'date', 'duration_hours' => 'integer', 'created_at' => 'datetime'];

    public function program() { return $this->belongsTo(TrainingProgram::class, 'program_id'); }
    public function teacher() { return $this->belongsTo(Teacher::class); }
}
