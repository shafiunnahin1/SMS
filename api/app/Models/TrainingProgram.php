<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D244 CPD.1: a training programme; the cost is recorded only (never posted to expenses or the cash book); never deleted
class TrainingProgram extends Model
{
    use BelongsToInstitution;

    public $timestamps = false;
    protected $fillable = ['institution_id', 'title', 'provider', 'type', 'start_date', 'end_date', 'duration_hours', 'venue', 'cost', 'funded_by'];
    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'duration_hours' => 'integer', 'cost' => 'decimal:2'];

    public function trainings() { return $this->hasMany(TeacherTraining::class, 'program_id'); }
}
