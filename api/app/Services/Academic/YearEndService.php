<?php

namespace App\Services\Academic;

use App\Models\{AcademicYear, Enrollment, Exam, ExamMarkSubmission, ExamSubject, Program, ResultSheet, YearStudent};

// D348 YE.3: the year-end page's summary - per class, how far each step is (read only; nothing is written)
class YearEndService
{
    /** $year = the coming academic year; the steps of this year's classes ①-③ and the coming year's places ④-⑥ */
    public function summary(AcademicYear $year): array
    {
        $cur = AcademicYear::where('is_current', true)->first();
        $rows = [];
        foreach (Program::classOrder()->get(['id', 'name', 'board_stage']) as $p) {
            $students = $cur ? Enrollment::where('program_id', $p->id)->where('academic_year_id', $cur->id)->where('status', 'active')->distinct()->pluck('student_id') : collect();
            $exams = $cur ? Exam::where(fn ($q) => $q->where('program_id', $p->id)->orWhereIn('batch_id', \App\Models\Batch::where('program_id', $p->id)->select('id')))
                ->where(fn ($q) => $q->whereNull('academic_year_id')->orWhere('academic_year_id', $cur->id))   // D397 BRD.2: not the examinees' exams
                ->where(fn ($q) => $q->where('academic_year', $cur->name)->orWhereBetween('start_date', [$cur->start_date->toDateString(), $cur->end_date->toDateString()]))
                ->pluck('id') : collect();
            $subjects = ExamSubject::whereIn('exam_id', $exams)->pluck('id');
            $marked = ExamMarkSubmission::whereIn('exam_subject_id', $subjects)->where('status', 'submitted')->count();
            $published = $cur ? ResultSheet::where('program_id', $p->id)->where('status', 'published')
                ->where(fn ($q) => $q->where('academic_year_id', $cur->id)->orWhereNull('academic_year_id'))->count() : 0;
            $promoted = YearStudent::where('academic_year_id', $year->id)->whereIn('student_id', $students)->where('status', '!=', 'cancelled')
                ->where(fn ($q) => $q->whereNotNull('promoted_at')->orWhere('source', 'repeat'))->count();
            $places = YearStudent::where('academic_year_id', $year->id)->where('program_id', $p->id)->where('status', '!=', 'cancelled');
            $rows[] = [
                'program' => ['id' => $p->id, 'name' => $p->name, 'board_stage' => $p->board_stage],
                // D349 YE.4: the SSC/HSC session(s) of this year's students in the class
                'sessions' => $p->board_stage && $cur ? Enrollment::where('program_id', $p->id)->where('academic_year_id', $cur->id)->where('status', 'active')
                    ->whereNotNull('session_label')->distinct()->orderBy('session_label')->pluck('session_label')->all() : [],
                'marks' => ['done' => $marked, 'total' => $subjects->count()],
                'result' => ['done' => min($published, 1), 'total' => 1, 'sheets' => $published],
                'promotion' => ['done' => $promoted, 'total' => $students->count()],
                'rolls' => ['done' => (clone $places)->whereNotNull('roll_no')->count(), 'total' => (clone $places)->count()],
                'sections' => ['done' => (clone $places)->whereNotNull('batch_id')->count(), 'total' => (clone $places)->count()],
                'fee' => ['done' => (clone $places)->where('status', 'confirmed')->count(), 'total' => (clone $places)->count()],
            ];
        }
        return ['academic_year' => ['id' => $year->id, 'name' => $year->name], 'current_year' => $cur ? ['id' => $cur->id, 'name' => $cur->name] : null, 'rows' => $rows];
    }
}
