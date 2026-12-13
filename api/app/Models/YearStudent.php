<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D300 AY.2: a student's place in a class of a coming academic year (admission or promotion)
class YearStudent extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'academic_year_id', 'program_id', 'group_id', 'student_id', 'source', 'roll_no', 'batch_id',
        'enrollment_id', 'status', 'admitted_at', 'created_by'];

    protected $casts = ['admitted_at' => 'date', 'roll_no' => 'integer'];

    public function student() { return $this->belongsTo(Student::class); }
    public function program() { return $this->belongsTo(Program::class); }
    public function group()   { return $this->belongsTo(AcademicGroup::class, 'group_id'); }
    public function batch()   { return $this->belongsTo(Batch::class); }
    public function year()    { return $this->belongsTo(AcademicYear::class, 'academic_year_id'); }
}
