<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class Exam extends Model
{
    use BelongsToInstitution;

    const UPDATED_AT = null;

    protected $fillable = [
        'institution_id',
        'exam_group_id',   // D297 (2)
        'name',
        'program_id',
        'batch_id',
        'exam_type',
        'academic_year',
        'start_date',
        'end_date',
        'start_time',
        'end_time',
        'status',
        'admit_card_available',
        'admit_card_from',
        'exam_center',
        'admit_card_instructions',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'admit_card_available' => 'boolean',
        'admit_card_from' => 'date',
    ];

    public function group() { return $this->belongsTo(ExamGroup::class, 'exam_group_id'); }   // D297
    public function program() { return $this->belongsTo(Program::class); }
    public function batch() { return $this->belongsTo(Batch::class); }

    /** whose students sit it: null = every section of the class; an exam of the whole-class list (D399) keeps them after they get a section */
    public function batchIds(): ?array
    {
        if (!$this->batch_id) return null;
        $b = Batch::find($this->batch_id);
        if (!$b?->whole_class) return [(int) $this->batch_id];
        return Batch::where('academic_year_id', $b->academic_year_id)->where('program_id', $b->program_id)->where('group_id', $b->group_id)->pluck('id')->map(fn ($v) => (int) $v)->all();
    }
    public function subjects() { return $this->hasMany(ExamSubject::class); }
    public function results() { return $this->hasMany(Result::class); }
}
