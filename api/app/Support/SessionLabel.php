<?php

namespace App\Support;

use App\Models\{Enrollment, Program, Student};

// D349 YE.4: a student's SSC/HSC session label and the examinee mark (a final-stage class 10 / 12 kept after the year switch)
class SessionLabel
{
    /** null = no board stage; ['label' => '2024-25', 'exam' => 'ssc'|'hsc', 'examinee' => bool] */
    public static function forStudent(Student $s): ?array
    {
        $e = Enrollment::where('student_id', $s->id)->where('status', 'active')->orderByDesc('is_primary')->orderBy('id')->first();
        if (!$e || !$e->session_label) return null;
        $stage = Program::whereKey($e->program_id)->value('board_stage');
        if (!$stage) return null;
        return ['label' => $e->session_label, 'exam' => explode('_', $stage)[0],
            'examinee' => Examinees::year($e) !== null];   // D397: one rule for who is an examinee
    }
}
