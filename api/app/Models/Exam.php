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
        'academic_year_id',   // D397 BRD.2: whose students sit it; null = the whole class as it is now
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
    public function studentsYear() { return $this->belongsTo(AcademicYear::class, 'academic_year_id'); }   // D397 BRD.2

    /** whose students sit it: null = every section of the class; D397 BRD.2: with an academic year the sections of that year ([0] = it has none); an exam of the whole-class list (D399) keeps them after they get a section */
    public function batchIds(): ?array
    {
        if (!$this->batch_id) return $this->academic_year_id ? (self::sectionsOf((int) $this->program_id, (int) $this->academic_year_id) ?: [0]) : null;
        $b = Batch::find($this->batch_id);
        if (!$b?->whole_class) return [(int) $this->batch_id];
        return Batch::where('academic_year_id', $b->academic_year_id)->where('program_id', $b->program_id)->where('group_id', $b->group_id)->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    /** the sections of a class in one academic year; a section without a year belongs to the current one */
    public static function sectionsOf(int $programId, int $yearId): array
    {
        $current = AcademicYear::whereKey($yearId)->where('is_current', true)->exists();
        return Batch::where('program_id', $programId)->where(fn ($q) => $q->where('academic_year_id', $yearId)->when($current, fn ($w) => $w->orWhereNull('academic_year_id')))
            ->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    /**
     * The enrollments that sit it. Without an academic year: the active ones, as they are now. D397 BRD.2: with one, that year's students
     * also after they were promoted or archived (not who left or moved to another section); one row per student and section.
     */
    public function enrollments(): \Illuminate\Database\Eloquent\Builder
    {
        $q = Enrollment::where('enrollments.program_id', $this->program_id)->when($this->batchIds(), fn ($w, $ids) => $w->whereIn('enrollments.batch_id', $ids));
        if (!$this->academic_year_id) return $q->where('enrollments.status', 'active');
        return $q->whereIn('enrollments.status', self::SAT)->whereHas('student')
            ->whereNotExists(fn ($n) => $n->from('enrollments as later')->whereColumn('later.student_id', 'enrollments.student_id')->whereColumn('later.program_id', 'enrollments.program_id')
                ->whereColumn('later.academic_year_id', 'enrollments.academic_year_id')->whereIn('later.status', self::SAT)
                ->where(fn ($o) => $o->whereRaw("later.status = 'active' AND enrollments.status <> 'active'")
                    ->orWhereRaw("later.id > enrollments.id AND (later.status = 'active') = (enrollments.status = 'active')")));
    }

    private const SAT = ['active', 'completed', 'promoted'];

    /** D397 BRD.2: the exams of the classes these students are in now, without another academic year's */
    public function scopeForStudents($q, iterable $studentIds)
    {
        $in = Enrollment::whereIn('student_id', $studentIds)->where('status', 'active')->with('batch:id,academic_year_id')->get(['id', 'program_id', 'batch_id']);
        return $q->where(function ($w) use ($in) {
            if ($in->isEmpty()) $w->whereRaw('1 = 0');
            foreach ($in as $e) {
                $year = $e->batch?->academic_year_id;
                $w->orWhere(fn ($x) => $x->where('program_id', $e->program_id)->when($year, fn ($y) => $y->where(fn ($z) => $z->whereNull('academic_year_id')->orWhere('academic_year_id', $year))));
            }
        });
    }

    public function subjects() { return $this->hasMany(ExamSubject::class); }
    public function results() { return $this->hasMany(Result::class); }
}
