<?php

namespace App\Support;

use App\Models\{AcademicYear, Enrollment, Program, Student};

// D349 YE.4: a student's SSC/HSC session label and the examinee mark (a final-stage class 10 / 12 kept after the year switch)
class SessionLabel
{
    /** null = no board stage; ['label' => '2024-25', 'exam' => 'ssc'|'hsc', 'examinee' => bool] */
    public static function forStudent(Student $s): ?array
    {
        $e = Enrollment::where('student_id', $s->id)->where('status', 'active')->orderByDesc('is_primary')->orderBy('id')->first(['id', 'program_id', 'academic_year_id', 'session_label']);
        if (!$e || !$e->session_label) return null;
        $stage = Program::whereKey($e->program_id)->value('board_stage');
        if (!$stage) return null;
        $current = AcademicYear::where('is_current', true)->value('id');
        return ['label' => $e->session_label, 'exam' => explode('_', $stage)[0],
            'examinee' => str_ends_with($stage, '_final') && $e->academic_year_id && $current && (int) $e->academic_year_id !== (int) $current];
    }
}
