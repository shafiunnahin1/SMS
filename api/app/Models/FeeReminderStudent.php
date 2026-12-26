<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\{Model, Relations\BelongsTo};

// D377 (10) DUE.2: a student chosen for the automatic reminders (include) or left out of them (exclude); no row = neither
class FeeReminderStudent extends Model
{
    use BelongsToInstitution;

    public $timestamps = false;

    protected $fillable = ['institution_id', 'student_id', 'choice', 'created_by'];

    public function student(): BelongsTo { return $this->belongsTo(Student::class); }
}
