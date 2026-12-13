<?php

namespace App\Services\Academic;

use App\Exceptions\BusinessException;
use App\Models\{AcademicYear, AuditLog, Enrollment, Exam, ExamGroup, ExamSubject, Program, Result, RollSetup, YearStudent};
use Illuminate\Support\Facades\DB;

// D300 (5) AY.3: rolls of a class in a coming year. Each chosen exam group of the previous year gives a student's percentage
// (the average over that group's exams the student sat); the weighted sum ranks the whole class. Students with no result in
// any chosen group (newcomers from outside) follow in admission order. Applying writes year_students.roll_no.
class RollSetupService
{
    public function show(AcademicYear $year, int $programId): array
    {
        Program::findOrFail($programId);
        $setup = RollSetup::where('academic_year_id', $year->id)->where('program_id', $programId)->first();
        $prev = (int) $year->start_date->format('Y') - 1;
        return [
            'program_id' => $programId,
            'weights' => $setup?->weights ?? [],
            'applied_at' => $setup?->applied_at?->toIso8601String(),
            // exam groups of the previous year first (then older ones), newest first
            'exam_groups' => ExamGroup::where('academic_year', '<=', $prev)->orderByDesc('academic_year')->orderBy('id')->get(['id', 'name', 'academic_year'])
                ->map(fn ($g) => ['id' => $g->id, 'name' => $g->name, 'academic_year' => $g->academic_year])->values()->all(),
            'rows' => $this->rank($year, $programId, $setup?->weights ?? []),
        ];
    }

    public function save(AcademicYear $year, int $programId, array $weights, ?int $actorId): array
    {
        Program::findOrFail($programId);
        $weights = $this->check($weights);
        $setup = RollSetup::updateOrCreate(['academic_year_id' => $year->id, 'program_id' => $programId], ['weights' => $weights, 'updated_by' => $actorId]);
        AuditLog::record('roll_setup.saved', $setup);
        return $this->show($year, $programId);
    }

    /** The ranked rolls are written on the class's places (before or after the year starts) */
    public function apply(AcademicYear $year, int $programId, ?int $actorId): array
    {
        $setup = RollSetup::where('academic_year_id', $year->id)->where('program_id', $programId)->first();
        if (!$setup || !$setup->weights) throw new BusinessException('no roll setup', 'roll_setup_missing', 422);
        DB::transaction(function () use ($year, $programId, $setup, $actorId) {
            foreach ($this->rank($year, $programId, $setup->weights) as $r) {
                YearStudent::whereKey($r['id'])->update(['roll_no' => $r['roll_no']]);
            }
            $setup->update(['applied_at' => now(), 'updated_by' => $actorId]);
        });
        AuditLog::record('roll_setup.applied', $setup);
        return $this->show($year, $programId);
    }

    /** At least one exam group, each once, whole percentages adding up to 100 */
    private function check(array $weights): array
    {
        $ids = array_map(fn ($w) => (int) $w['exam_group_id'], $weights);
        if (count($ids) !== count(array_unique($ids))) throw new BusinessException('exam group twice', 'roll_weights_invalid', 422);
        if (array_sum(array_map(fn ($w) => (int) $w['percent'], $weights)) !== 100) throw new BusinessException('percentages must add up to 100', 'roll_weights_sum', 422);
        foreach ($ids as $id) ExamGroup::findOrFail($id);
        return array_map(fn ($w) => ['exam_group_id' => (int) $w['exam_group_id'], 'percent' => (int) $w['percent']], $weights);
    }

    /** Merit of the whole class, then newcomers in admission order; rolls 1..n */
    public function rank(AcademicYear $year, int $programId, array $weights): array
    {
        $places = YearStudent::where('academic_year_id', $year->id)->where('program_id', $programId)->where('status', '!=', 'cancelled')
            ->with(['student.user:id,name', 'group:id,name'])->orderBy('admitted_at')->orderBy('id')->get();
        $ids = $places->pluck('student_id')->all();
        $pct = [];   // [exam_group_id][student_id] => average percentage
        foreach ($weights as $w) $pct[$w['exam_group_id']] = $this->groupPercent((int) $w['exam_group_id'], $ids);
        $oldRoll = Enrollment::whereIn('student_id', $ids)->whereIn('status', ['active', 'completed', 'promoted'])->orderByDesc('id')->get(['student_id', 'roll_no'])
            ->unique('student_id')->pluck('roll_no', 'student_id');

        $rows = $places->map(function (YearStudent $y) use ($weights, $pct, $oldRoll) {
            $score = 0.0; $sat = false;
            foreach ($weights as $w) {
                $p = $pct[$w['exam_group_id']][$y->student_id] ?? null;
                if ($p === null) continue;
                $sat = true;
                $score += $p * $w['percent'] / 100;
            }
            return ['id' => $y->id, 'student' => ['id' => $y->student_id, 'student_id' => $y->student?->student_id, 'name' => $y->student?->user?->name],
                'group' => $y->group?->name, 'source' => $y->source, 'score' => $sat ? round($score, 2) : null, 'old_roll' => $oldRoll[$y->student_id] ?? null,
                'current_roll' => $y->roll_no, 'roll_no' => null];
        });
        $merit = $rows->filter(fn ($r) => $r['score'] !== null)
            ->sort(fn ($a, $b) => [$b['score'], $a['old_roll'] ?? PHP_INT_MAX, $a['student']['id']] <=> [$a['score'], $b['old_roll'] ?? PHP_INT_MAX, $b['student']['id']]);
        $out = $merit->concat($rows->filter(fn ($r) => $r['score'] === null))->values()->all();   // newcomers keep admission order
        foreach ($out as $i => &$r) $r['roll_no'] = $i + 1;
        return $out;
    }

    /** A student's average percentage over the exams of one group they have results in */
    private function groupPercent(int $groupId, array $studentIds): array
    {
        if (!$studentIds) return [];
        $examIds = Exam::where('exam_group_id', $groupId)->pluck('id');
        $full = ExamSubject::whereIn('exam_id', $examIds)->get(['exam_id', 'subject_id', 'full_marks'])->keyBy(fn ($s) => $s->exam_id . ':' . $s->subject_id);
        $per = [];   // [student][exam] => [got, full]
        foreach (Result::whereIn('exam_id', $examIds)->whereIn('student_id', $studentIds)->get(['exam_id', 'student_id', 'subject_id', 'marks_obtained']) as $r) {
            $f = $full[$r->exam_id . ':' . $r->subject_id] ?? null;
            if (!$f) continue;
            $per[$r->student_id][$r->exam_id][0] = ($per[$r->student_id][$r->exam_id][0] ?? 0) + (float) ($r->marks_obtained ?? 0);
            $per[$r->student_id][$r->exam_id][1] = ($per[$r->student_id][$r->exam_id][1] ?? 0) + (float) $f->full_marks;
        }
        $out = [];
        foreach ($per as $sid => $exams) {
            $ps = array_map(fn ($e) => $e[1] > 0 ? $e[0] / $e[1] * 100 : 0, array_values($exams));
            $out[$sid] = array_sum($ps) / count($ps);
        }
        return $out;
    }
}
