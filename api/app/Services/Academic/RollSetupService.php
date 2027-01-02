<?php

namespace App\Services\Academic;

use App\Exceptions\BusinessException;
use App\Models\{AcademicYear, AuditLog, Enrollment, Exam, ExamGroup, ExamSubject, FinalResult, Program, Result, ResultSheet, RollSetup, YearStudent};
use Illuminate\Support\Facades\DB;

// D300 (5) AY.3: rolls of a class in a coming year. Each chosen exam group of the previous year gives a student's percentage
// (the average over that group's exams the student sat); the weighted sum ranks the whole class. Students with no result in
// any chosen group (newcomers from outside) follow in admission order. Applying writes year_students.roll_no.
class RollSetupService
{
    public function show(AcademicYear $year, int $programId, ?int $groupId = null): array
    {
        Program::findOrFail($programId);
        $setup = $this->setupQ($year, $programId, $groupId)->first();
        $prev = (int) $year->start_date->format('Y') - 1;
        return [
            'program_id' => $programId,
            'group_id' => $groupId,                                                                          // D351 RPG.1
            'weights' => $setup?->weights ?? [],
            'applied_at' => $setup?->applied_at?->toIso8601String(),
            'absent_rule' => $setup?->absent_rule ?? 'zero', 'tie_rule' => $setup?->tie_rule ?? 'old_roll',   // D317 RSU.1
            'result_sheet_id' => $setup?->result_sheet_id,                                                   // D345 FRR.2
            'locked_at' => $setup?->locked_at?->toIso8601String(),
            // exam groups of the previous year first (then older ones), newest first
            'exam_groups' => ExamGroup::where('academic_year', '<=', $prev)->orderByDesc('academic_year')->orderBy('id')->get(['id', 'name', 'academic_year'])
                ->map(fn ($g) => ['id' => $g->id, 'name' => $g->name, 'academic_year' => $g->academic_year])->values()->all(),
            'rows' => $this->rank($year, $programId, $setup?->weights ?? [], $setup?->absent_rule ?? 'zero', $setup?->tie_rule ?? 'old_roll', $setup?->result_sheet_id, $groupId),
        ];
    }

    /** $sheetId: false = leave as it is; null = the old way; an id = rolls from that published result sheet (D345 FRR.2) */
    public function save(AcademicYear $year, int $programId, array $weights, ?int $actorId, ?string $absentRule = null, ?string $tieRule = null, int|false|null $sheetId = false, ?int $groupId = null): array
    {
        Program::findOrFail($programId);
        $this->assertUnlocked($year, $programId, $groupId);
        $weights = $weights ? $this->check($weights) : [];
        if ($sheetId) $this->assertSheet($year, $programId, $sheetId, $groupId);
        $current = $this->setupQ($year, $programId, $groupId)->first();
        if (!$weights && !($sheetId ?: ($sheetId === false ? $current?->result_sheet_id : null))) throw new BusinessException('no roll setup', 'roll_setup_missing', 422);
        $setup = RollSetup::updateOrCreate(['academic_year_id' => $year->id, 'program_id' => $programId, 'academic_group_id' => $groupId], ['weights' => $weights, 'updated_by' => $actorId]
            + array_filter(['absent_rule' => $absentRule, 'tie_rule' => $tieRule]) + ($sheetId === false ? [] : ['result_sheet_id' => $sheetId]));
        AuditLog::record('roll_setup.saved', $setup);
        return $this->show($year, $programId, $groupId);
    }

    /** The ranked rolls are written on the class's places (before or after the year starts) */
    public function apply(AcademicYear $year, int $programId, ?int $actorId, ?int $groupId = null): array
    {
        $setup = $this->setupQ($year, $programId, $groupId)->first();
        if (!$setup || (!$setup->weights && !$setup->result_sheet_id)) throw new BusinessException('no roll setup', 'roll_setup_missing', 422);
        $this->assertUnlocked($year, $programId, $groupId);
        DB::transaction(function () use ($year, $programId, $setup, $actorId, $groupId) {
            $before = $this->placesQ($year, $programId, $groupId)->pluck('roll_no', 'id')->all();
            foreach ($this->rank($year, $programId, $setup->weights, $setup->absent_rule, $setup->tie_rule, $setup->result_sheet_id, $groupId) as $r) {
                if (!$r['manual']) YearStudent::whereKey($r['id'])->update(['roll_no' => $r['roll_no']]);   // a hand-set roll is already on the place
            }
            app(YearSectionService::class)->followMain($before);   // D399 YR.2
            $setup->update(['applied_at' => now(), 'updated_by' => $actorId]);
        });
        AuditLog::record('roll_setup.applied', $setup);
        return $this->show($year, $programId, $groupId);
    }

    /** D317 (F)(1): rolls set by hand before applying - [{id: place id, roll_no: int|null (null = back to the computed one)}] */
    public function manual(AcademicYear $year, int $programId, array $rows, ?int $actorId, ?int $groupId = null): array
    {
        $this->assertUnlocked($year, $programId, $groupId);
        DB::transaction(function () use ($year, $programId, $rows, $groupId) {
            $places = $this->placesQ($year, $programId, $groupId)->lockForUpdate()->get()->keyBy('id');
            $before = $places->map->roll_no->all();
            foreach ($rows as $row) {
                $y = $places->get((int) $row['id']) ?? throw new BusinessException('not a place of this class', 'roll_place_unknown', 422);
                $roll = $row['roll_no'] === null ? null : (int) $row['roll_no'];
                $y->roll_manual = $roll !== null;
                if ($roll !== null) $y->roll_no = $roll;
            }
            // D351 RPG.1: a roll is unique within one class + group + year (a class without groups: one list)
            // D399 YR.2: once the year has started every main roll is in use, set by hand or not
            $taken = $places->filter(fn ($y) => $y->roll_manual || ($y->status === 'active' && $y->roll_no !== null))->map(fn ($y) => ($y->group_id ?? 0) . ':' . $y->roll_no);
            if ($taken->count() !== $taken->unique()->count()) throw new BusinessException('two students cannot share a roll', 'roll_taken', 422);
            foreach ($places as $y) if ($y->isDirty()) { $y->save(); AuditLog::record('roll_setup.manual', $y, ['roll_manual' => $y->roll_manual]); }
            app(YearSectionService::class)->followMain($before);
        });
        return $this->show($year, $programId, $groupId);
    }

    /** D317 (F)(2): finalise - recompute, apply and hand edits change nothing until it is unlocked */
    public function lock(AcademicYear $year, int $programId, bool $locked, ?int $actorId, ?int $groupId = null): array
    {
        $setup = $this->setupQ($year, $programId, $groupId)->first();
        if (!$setup || !$setup->applied_at) throw new BusinessException('apply the rolls first', 'roll_setup_not_applied', 422);
        $setup->update($locked ? ['locked_at' => now(), 'locked_by' => $actorId] : ['locked_at' => null, 'locked_by' => null]);
        AuditLog::record($locked ? 'roll_setup.locked' : 'roll_setup.unlocked', $setup);
        return $this->show($year, $programId, $groupId);
    }

    /** D351 RPG.1: the setup of a class (null group = the whole class, as before) */
    private function setupQ(AcademicYear $year, int $programId, ?int $groupId)
    {
        return RollSetup::where('academic_year_id', $year->id)->where('program_id', $programId)
            ->when($groupId, fn ($q) => $q->where('academic_group_id', $groupId), fn ($q) => $q->whereNull('academic_group_id'));
    }

    /** D351 RPG.1: the open places of a class, of one group when one is given */
    private function placesQ(AcademicYear $year, int $programId, ?int $groupId)
    {
        return YearStudent::where('academic_year_id', $year->id)->where('program_id', $programId)->where('status', '!=', 'cancelled')
            ->when($groupId, fn ($q) => $q->where('group_id', $groupId));
    }

    private function assertUnlocked(AcademicYear $year, int $programId, ?int $groupId = null): void
    {
        if ($this->setupQ($year, $programId, $groupId)->whereNotNull('locked_at')->exists()) {
            throw new BusinessException('the rolls are final', 'roll_setup_locked', 422);
        }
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

    /**
     * D317 (F): merit of the returning students (absent rule: a missed exam group counts 0, or such a student goes after the ranked),
     * equal marks by the tie rule; then newcomers (no enrollment here in an earlier year) in admission order. Hand-set rolls stay
     * and the others take the free numbers in that order.
     */
    public function rank(AcademicYear $year, int $programId, array $weights, string $absentRule = 'zero', string $tieRule = 'old_roll', ?int $sheetId = null, ?int $groupId = null): array
    {
        if ($sheetId) return $this->rankBySheet($year, $programId, $sheetId, $groupId);
        $places = $this->placesQ($year, $programId, $groupId)
            ->with(['student.user:id,name', 'group:id,name'])->orderBy('admitted_at')->orderBy('id')->get();
        $ids = $places->pluck('student_id')->all();
        $zero = $absentRule === 'zero';
        $pct = [];   // [exam_group_id][student_id] => average percentage
        foreach ($weights as $w) $pct[$w['exam_group_id']] = $this->groupPercent((int) $w['exam_group_id'], $ids, $zero);
        $earlier = Enrollment::whereIn('student_id', $ids)->whereIn('status', ['active', 'pending', 'completed', 'promoted'])
            ->where(fn ($q) => $q->where('academic_year_id', '!=', $year->id)->orWhereNull('academic_year_id'))->orderByDesc('id')->get(['student_id', 'roll_no'])->unique('student_id');
        $oldRoll = $earlier->pluck('roll_no', 'student_id');
        $returning = array_flip($earlier->pluck('student_id')->all());
        $last = $tieRule === 'last_exam_then_old_roll' ? $this->lastExamPercent(array_column($weights, 'exam_group_id'), $ids) : [];

        $rows = $places->map(function (YearStudent $y) use ($weights, $pct, $oldRoll, $returning, $zero, $last) {
            $score = 0.0; $sat = false; $missed = false;
            foreach ($weights as $w) {
                $p = $pct[$w['exam_group_id']][$y->student_id] ?? null;
                if ($p === null) { $missed = true; continue; }
                $sat = true;
                $score += $p * $w['percent'] / 100;
            }
            $new = !isset($returning[$y->student_id]);
            $ranked = !$new && $weights && ($zero || $sat);
            return ['id' => $y->id, 'student' => ['id' => $y->student_id, 'student_id' => $y->student?->student_id, 'name' => $y->student?->user?->name],
                'group' => $y->group?->name, 'source' => $y->source, 'score' => $ranked ? round($score, 2) : null, 'old_roll' => $oldRoll[$y->student_id] ?? null,
                'newcomer' => $new, 'missed' => !$new && $missed, 'last_exam' => $last[$y->student_id] ?? 0.0,
                'manual' => (bool) $y->roll_manual, 'current_roll' => $y->roll_no, 'roll_no' => $y->roll_manual ? $y->roll_no : null];
        });
        $key = fn ($r) => $tieRule === 'last_exam_then_old_roll' ? [-$r['score'], -$r['last_exam'], $r['old_roll'] ?? PHP_INT_MAX, $r['student']['id']]
            : [-$r['score'], $r['old_roll'] ?? PHP_INT_MAX, $r['student']['id']];
        $merit = $rows->filter(fn ($r) => $r['score'] !== null)->sort(fn ($a, $b) => $key($a) <=> $key($b));
        $unranked = $rows->filter(fn ($r) => $r['score'] === null && !$r['newcomer']);   // the absent rule `last`
        $out = $merit->concat($unranked)->concat($rows->filter(fn ($r) => $r['newcomer']))->values()->all();   // newcomers keep admission order
        $taken = array_flip(array_filter(array_map(fn ($r) => $r['manual'] ? $r['roll_no'] : null, $out)));
        $n = 1;
        foreach ($out as &$r) {
            if ($r['manual']) continue;
            while (isset($taken[$n])) $n++;
            $r['roll_no'] = $n++;
        }
        unset($r);
        usort($out, fn ($a, $b) => $a['roll_no'] <=> $b['roll_no']);
        return array_map(function ($r) { unset($r['last_exam']); return $r; }, $out);
    }

    /**
     * D345 FRR.2: the published result sheets of the previous academic year (and those without a year), optionally of one class,
     * with each student's pass, total and position. Read only.
     */
    public function sheets(AcademicYear $year, ?int $programId = null): array
    {
        $prev = AcademicYear::whereYear('start_date', (int) $year->start_date->format('Y') - 1)->pluck('id')->all();
        $sheets = ResultSheet::with('program:id,name')->where('status', 'published')->when($programId, fn ($q) => $q->where('program_id', $programId))
            ->where(fn ($q) => $q->whereNull('academic_year_id')->orWhereIn('academic_year_id', $prev ?: [0]))->orderByDesc('published_at')->orderByDesc('id')->get();
        $results = FinalResult::whereIn('result_sheet_id', $sheets->pluck('id'))->get(['result_sheet_id', 'student_id', 'is_pass', 'total_percentage', 'position_program'])->groupBy('result_sheet_id');
        return $sheets->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'version' => $s->version, 'program_id' => $s->program_id, 'program' => $s->program?->name,
            'academic_year_id' => $s->academic_year_id, 'published_at' => $s->published_at?->toIso8601String(),
            'results' => ($results[$s->id] ?? collect())->map(fn ($r) => ['student_id' => $r->student_id, 'is_pass' => (bool) $r->is_pass,
                'total_percentage' => $r->total_percentage, 'position' => $r->position_program])->values()->all()])->values()->all();
    }

    /** a published sheet of the previous (or no) year that has at least one of this class's students */
    private function assertSheet(AcademicYear $year, int $programId, int $sheetId, ?int $groupId = null): void
    {
        $ok = collect($this->sheets($year))->firstWhere('id', $sheetId);
        $ids = $this->placesQ($year, $programId, $groupId)->pluck('student_id')->all();
        if (!$ok || !array_intersect($ids, array_column($ok['results'], 'student_id'))) throw new BusinessException('not a published sheet of this class', 'roll_sheet_invalid', 422);
    }

    /**
     * D345 FRR.2, D346: rolls from a published result sheet - everyone with a result on it by total (pass, fail or special promotion
     * alike; equal totals by old roll, then student), then returning students without a result, then newcomers in admission order.
     * Hand-set rolls stay; the others take the free numbers in that order.
     */
    private function rankBySheet(AcademicYear $year, int $programId, int $sheetId, ?int $groupId = null): array
    {
        $places = $this->placesQ($year, $programId, $groupId)
            ->with(['student.user:id,name', 'group:id,name'])->orderBy('admitted_at')->orderBy('id')->get();
        $ids = $places->pluck('student_id')->all();
        $final = FinalResult::where('result_sheet_id', $sheetId)->whereIn('student_id', $ids)->get(['student_id', 'is_pass', 'total_percentage', 'position_program'])->keyBy('student_id');
        $earlier = Enrollment::whereIn('student_id', $ids)->whereIn('status', ['active', 'pending', 'completed', 'promoted'])
            ->where(fn ($q) => $q->where('academic_year_id', '!=', $year->id)->orWhereNull('academic_year_id'))->orderByDesc('id')->get(['student_id', 'roll_no'])->unique('student_id');
        $oldRoll = $earlier->pluck('roll_no', 'student_id');
        $returning = array_flip($earlier->pluck('student_id')->all());
        $rows = $places->map(function (YearStudent $y) use ($final, $oldRoll, $returning) {
            $f = $final->get($y->student_id);
            $new = !isset($returning[$y->student_id]) && !$f;
            $band = $new ? 2 : (!$f ? 1 : 0);                                         // D346: no pass/fail bands
            return ['id' => $y->id, 'student' => ['id' => $y->student_id, 'student_id' => $y->student?->student_id, 'name' => $y->student?->user?->name],
                'group' => $y->group?->name, 'source' => $y->source, 'score' => $f?->total_percentage !== null ? round((float) $f->total_percentage, 2) : null,
                'old_roll' => $oldRoll[$y->student_id] ?? null, 'newcomer' => $new, 'missed' => $band === 1, 'band' => $band,
                'position' => $f?->position_program, 'passed' => $f ? (bool) $f->is_pass : null,
                'manual' => (bool) $y->roll_manual, 'current_roll' => $y->roll_no, 'roll_no' => $y->roll_manual ? $y->roll_no : null];
        })->values()->all();
        $order = array_keys($rows);
        usort($order, function ($a, $b) use ($rows) {
            $x = $rows[$a]; $y = $rows[$b];
            if ($x['band'] !== $y['band']) return $x['band'] <=> $y['band'];
            if ($x['band'] === 2) return $a <=> $b;                                    // newcomers keep admission order
            return [-($x['score'] ?? -1), $x['old_roll'] ?? PHP_INT_MAX, $x['student']['id']] <=> [-($y['score'] ?? -1), $y['old_roll'] ?? PHP_INT_MAX, $y['student']['id']];
        });
        $out = array_map(fn ($i) => $rows[$i], $order);
        $taken = array_flip(array_filter(array_map(fn ($r) => $r['manual'] ? $r['roll_no'] : null, $out)));
        $n = 1;
        foreach ($out as &$r) {
            if ($r['manual']) continue;
            while (isset($taken[$n])) $n++;
            $r['roll_no'] = $n++;
        }
        unset($r);
        usort($out, fn ($a, $b) => $a['roll_no'] <=> $b['roll_no']);
        return array_map(function ($r) { unset($r['band']); return $r; }, $out);
    }

    /** D317 tie rule: each student's percentage in the latest exam (by date, then id) of the chosen groups that the class sat */
    private function lastExamPercent(array $groupIds, array $studentIds): array
    {
        if (!$groupIds || !$studentIds) return [];
        $exam = Exam::whereIn('exam_group_id', $groupIds)->whereIn('id', Result::whereIn('student_id', $studentIds)->select('exam_id'))
            ->orderByDesc('start_date')->orderByDesc('id')->first();
        if (!$exam) return [];
        $full = ExamSubject::where('exam_id', $exam->id)->pluck('full_marks', 'subject_id');
        $out = [];
        foreach (Result::where('exam_id', $exam->id)->whereIn('student_id', $studentIds)->get(['student_id', 'subject_id', 'marks_obtained'])->groupBy('student_id') as $sid => $rs) {
            $f = $rs->sum(fn ($r) => (float) ($full[$r->subject_id] ?? 0));
            $out[$sid] = $f > 0 ? $rs->sum(fn ($r) => (float) ($r->marks_obtained ?? 0)) / $f * 100 : 0.0;
        }
        return $out;
    }

    /** A student's average percentage over the exams of one group they have results in */
    private function groupPercent(int $groupId, array $studentIds, bool $zero = false): array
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
        $sat = count(array_unique(array_merge(...array_map('array_keys', array_values($per) ?: [[]]))));   // the group's exams this class sat
        foreach ($per as $sid => $exams) {
            $ps = array_map(fn ($e) => $e[1] > 0 ? $e[0] / $e[1] * 100 : 0, array_values($exams));
            $out[$sid] = array_sum($ps) / ($zero ? max(1, $sat) : count($ps));   // D317: an exam the student missed counts 0
        }
        if ($zero && $per) foreach ($studentIds as $sid) $out[$sid] ??= 0.0;   // missed the whole group: 0 (only newcomers are left out, by rank())
        return $out;
    }
}
