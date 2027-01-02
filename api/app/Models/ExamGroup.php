<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D297 (1): an exam group (1st term, half-yearly, annual, weekly, practice ...); the name is free text, the classes are in exam_group_programs
class ExamGroup extends Model
{
    use BelongsToInstitution;

    /** Name suggestions only (the screen offers them; any name is allowed) */
    public const SUGGESTIONS = ['১ম সাময়িক পরীক্ষা', '২য় সাময়িক পরীক্ষা', '৩য় সাময়িক পরীক্ষা', 'ষাণ্মাসিক পরীক্ষা', 'বার্ষিক পরীক্ষা', 'ক্লাস টেস্ট', 'সাপ্তাহিক পরীক্ষা', 'অনুশীলন পরীক্ষা'];

    /** D341 EXF.3: main exam or continuous assessment (the final result rule uses it, FRR.1) */
    public const KINDS = ['main', 'continuous'];

    protected $fillable = ['institution_id', 'name', 'academic_year', 'kind', 'note'];
    protected $casts = ['academic_year' => 'integer'];

    public function programs() { return $this->belongsToMany(Program::class, 'exam_group_programs')->withPivot('institution_id'); }
    public function exams() { return $this->hasMany(Exam::class); }
}
