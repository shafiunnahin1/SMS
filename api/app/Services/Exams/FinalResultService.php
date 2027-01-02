<?php

namespace App\Services\Exams;

use App\Exceptions\BusinessException;
use App\Models\{Batch, Enrollment, Exam, ExamGroup, ExamSubject, FinalResult, Result, ResultSheet, Student, Subject};
use App\Services\InstitutionSettings;
use App\Support\Tenancy;
use Illuminate\Support\Facades\DB;

// D197 AAD.2 (academics-advanced.md section 1.3): FinalResultService::compute(ResultSheet).
// Per student s and subject b: each component's percentage p(c) = results.percentage (best_of: the mean of the best k);
// absent -> 0 (zero) or left out (exclude); no mark -> refused (error) or left out (skip_redistribute); left-out weight is shared
// by the rest (weighted = sum w*p / sum w kept). A component whose exam(s) do not have subject b is not part of b.
// Grade / point from the institution's grading scale (the same table as ResultService). total = full-marks-weighted mean of the
// subjects; pass by pass_rule; GPA 0.00 on any fail; positions: passed students by total, a tie shares the rank, failed have none.
class FinalResultService
{
    /** @return array{computed: int, missing: array} - nothing is written while anything is missing under the `error` policy */
    public function compute(ResultSheet $sheet): array
    {
        if ($sheet->status === 'published') throw new BusinessException('published', 'result_sheet_published', 422);
        $rule = $sheet->rule;
        $comps = $this->components($sheet);
        $examIds = array_merge(...array_column($comps, 'exams'));
        $students = $this->students($sheet, $examIds);
        $subjectsOf = ExamSubject::whereIn('exam_id', $examIds)->get(['exam_id', 'subject_id'])->groupBy('exam_id')->map(fn ($r) => $r->pluck('subject_id')->all());
        $subjectIds = array_values(array_unique(array_merge(...array_values($subjectsOf->all() ?: [[]]))));
        $subjects = Subject::with('groupLinks')->whereIn('id', $subjectIds)->orderBy('id')->get(['id', 'name', 'full_marks', 'group_id', 'is_optional', 'religion'])->keyBy('id');
        $res = []; $hasResult = [];
        foreach (Result::whereIn('exam_id', $examIds)->whereIn('student_id', array_keys($students))->get(['exam_id', 'student_id', 'subject_id', 'percentage', 'is_absent', 'is_pass']) as $r) {
            $res[$r->exam_id][$r->student_id][$r->subject_id] = $r;
            $hasResult[$r->student_id][$r->subject_id] = true;
        }
        $takes = $this->takes($sheet, $students);
        $scale = \App\Support\GradingScale::rowsOrFail();   // D214 MAD.4
        $useGpa = (bool) ($rule['use_gpa'] ?? app(InstitutionSettings::class)->general(Tenancy::current())['use_gpa']);
        $passPct = (float) $rule['pass_percent'];
        $missing = [];
        $rows = [];
        $maxFail = (int) ($rule['max_fail_subjects'] ?? 0);
        $byTie = ($rule['tie_rule'] ?? 'shared') === 'last_main_then_roll';
        $tieComp = $byTie ? $this->lastMain($rule['components']) : null;
        $tieNum = [];
        $rolls = $byTie ? Enrollment::where('program_id', $sheet->program_id)->whereIn('student_id', array_keys($students))->whereNotNull('roll_no')
            ->when($this->yearOf($examIds), fn ($q) => $q->whereIn('batch_id', array_values(array_filter($students))))   // D397 BRD.2: a repeater's roll of that year
            ->orderBy('id')->pluck('roll_no', 'student_id')->map(fn ($r) => (int) $r)->all() : [];
        foreach ($students as $sid => $batchId) {
            $details = [];
            foreach ($subjects as $b) {
                if (!isset($hasResult[$sid][$b->id]) && !$takes($sid, $b)) continue;   // D314: another religion's, another group's (D308) or another's 4th subject
                $num = 0.0; $den = 0.0; $parts = []; $everyExamPass = true;
                foreach ($comps as $ci => $c) {
                    $exams = array_values(array_filter($c['exams'], fn ($e) => in_array($b->id, $subjectsOf[$e] ?? [], true)));
                    if (!$exams) continue;
                    $present = []; $absent = false; $gone = false;
                    foreach ($exams as $e) {
                        $r = $res[$e][$sid][$b->id] ?? null;
                        if (!$r) { $gone = true; continue; }
                        if ($r->is_absent) { $absent = true; continue; }
                        $present[] = ['p' => (float) $r->percentage, 'pass' => (bool) $r->is_pass];
                    }
                    if ($c['avg']) {                                         // D343 FRR.1: the mean of the continuous groups' exams
                        if ($gone) $c['k'] = count($exams);                  // a missing mark: the missing-marks policy below
                        else {
                            if ($absent && $rule['absent_policy'] !== 'exclude') { while (count($present) < count($exams)) $present[] = ['p' => 0.0, 'pass' => false]; }
                            $c['k'] = max(count($present), 1);
                        }
                    }
                    $need = $c['k'] ?? 1;
                    if (count($present) >= $need) {
                        usort($present, fn ($x, $y) => $y['p'] <=> $x['p']);
                        $best = array_slice($present, 0, $need);
                        $p = array_sum(array_column($best, 'p')) / $need;
                        if (in_array(false, array_column($best, 'pass'), true)) $everyExamPass = false;
                    } elseif ($absent && !$gone) {
                        if ($rule['absent_policy'] === 'exclude') continue;
                        $p = 0.0; $everyExamPass = false;
                    } elseif ($rule['missing_subject_policy'] === 'error') {
                        $missing[] = ['student_id' => $sid, 'subject_id' => $b->id, 'subject' => $b->name, 'component' => $ci + 1];
                        continue;
                    } else {
                        continue;                                            // skip_redistribute
                    }
                    $parts[] = ['component' => $ci + 1, 'percentage' => round($p, 2), 'weight' => $c['w']];
                    if ($ci === $tieComp) $tieNum[$sid] = ($tieNum[$sid] ?? 0) + $p * (float) ($b->full_marks ?? 100);
                    $num += $c['w'] * $p; $den += $c['w'];
                }
                if ($den <= 0) continue;
                $weighted = round($num / $den, 2);
                $subjectPass = $weighted >= $passPct && ($rule['pass_rule'] !== 'every_subject_every_exam' || $everyExamPass);
                $row = collect($scale)->first(fn ($x) => $weighted >= $x['min']);
                $failed = $rule['pass_rule'] !== 'total_only' && !$subjectPass;
                $details[] = ['subject_id' => $b->id, 'subject' => $b->name, 'full_marks' => (float) ($b->full_marks ?? 100), 'components' => $parts, 'weighted' => $weighted,
                    'grade' => $failed ? 'F' : $row['grade'], 'point' => $failed ? 0.0 : (float) $row['point'], 'is_pass' => $subjectPass];
            }
            $full = array_sum(array_column($details, 'full_marks'));
            $total = $full > 0 ? round(array_sum(array_map(fn ($d) => $d['weighted'] * $d['full_marks'], $details)) / $full, 2) : null;
            $fails = count(array_filter($details, fn ($d) => !$d['is_pass']));      // D343 FRR.1: up to max_fail_subjects failed subjects still pass
            $isPass = $total !== null && ($rule['pass_rule'] === 'total_only' ? $total >= $passPct : $fails <= $maxFail && $details !== []);
            $g = $total === null ? null : collect($scale)->first(fn ($x) => $total >= $x['min']);
            $rows[$sid] = ['tie' => $full > 0 ? round(($tieNum[$sid] ?? 0) / $full, 4) : 0.0, 'roll' => $rolls[$sid] ?? PHP_INT_MAX, 'batch' => $batchId, 'total_percentage' => $total, 'is_pass' => $isPass, 'grade' => $g ? ($isPass ? $g['grade'] : 'F') : null,
                'gpa' => $useGpa && $total !== null ? ($isPass ? round(array_sum(array_column($details, 'point')) / max(count($details), 1), 2) : 0.00) : null, 'details' => $details];
        }
        if ($missing) return ['computed' => 0, 'missing' => $missing];
        $this->rank($rows, null, 'position_program', $byTie);
        foreach (array_filter(array_unique(array_column($rows, 'batch'))) as $bid) $this->rank($rows, (int) $bid, 'position_batch', $byTie);
        DB::transaction(function () use ($sheet, $rows) {
            FinalResult::where('result_sheet_id', $sheet->id)->delete();
            foreach ($rows as $sid => $r) {
                FinalResult::create(['result_sheet_id' => $sheet->id, 'student_id' => $sid, 'total_percentage' => $r['total_percentage'], 'gpa' => $r['gpa'], 'grade' => $r['grade'],
                    'position_program' => $r['position_program'] ?? null, 'position_batch' => $r['position_batch'] ?? null, 'is_pass' => $r['is_pass'], 'details' => $r['details']]);
            }
        });
        return ['computed' => count($rows), 'missing' => []];
    }

    /** student id => batch id: active enrollments of the program (and batch), plus completed / promoted ones of the sheet's year;
     *  D397 BRD.2: exams of one academic year's students = only those students */
    public function students(ResultSheet $sheet, array $examIds = []): array
    {
        if ($year = $this->yearOf($examIds)) {
            $exam = new Exam(['program_id' => $sheet->program_id, 'batch_id' => $sheet->batch_id, 'academic_year_id' => $year]);
            return $exam->enrollments()->orderBy('id')->get(['student_id', 'batch_id'])->unique('student_id')->mapWithKeys(fn ($e) => [$e->student_id => $e->batch_id])->all();
        }
        return Enrollment::where('program_id', $sheet->program_id)->when($sheet->batch_id, fn ($q) => $q->where('batch_id', $sheet->batch_id))
            ->where(fn ($q) => $q->where('status', 'active')->when($sheet->academic_year_id, fn ($w) => $w->orWhere(fn ($y) => $y->whereIn('status', ['completed', 'promoted'])->where('academic_year_id', $sheet->academic_year_id))))
            ->orderBy('id')->get(['student_id', 'batch_id'])->unique('student_id')->mapWithKeys(fn ($e) => [$e->student_id => $e->batch_id])->all();
    }

    /** the one academic year of the exams' students; null = not set, or of more than one */
    private function yearOf(array $examIds): ?int
    {
        $years = Exam::whereIn('id', $examIds)->whereNotNull('academic_year_id')->distinct()->pluck('academic_year_id');
        return $years->count() === 1 ? (int) $years[0] : null;
    }

    /** D314: does student s take subject b (group D308, religion D314, an optional subject only for who chose it) */
    private function takes(ResultSheet $sheet, array $students): \Closure
    {
        $optional = Enrollment::where('program_id', $sheet->program_id)->whereIn('student_id', array_keys($students))->orderBy('id')->get(['student_id', 'batch_id', 'optional_subject_id'])
            ->filter(fn ($e) => (int) $e->batch_id === (int) $students[$e->student_id])->mapWithKeys(fn ($e) => [$e->student_id => $e->optional_subject_id ? (int) $e->optional_subject_id : null])->all();
        $groups = Batch::whereIn('id', array_values(array_filter($students)))->pluck('group_id', 'id')->all();
        $religions = Student::whereIn('id', array_keys($students))->pluck('religion', 'id')->all();
        return function (int $sid, Subject $b) use ($students, $optional, $groups, $religions): bool {
            $g = $groups[$students[$sid]] ?? null;
            if (!$b->forGroup($g ? (int) $g : null)) return false;
            if (!\App\Support\Religion::takes($b->religion, $religions[$sid] ?? null)) return false;
            return !$b->is_optional || ($optional[$sid] ?? null) === (int) $b->id;
        };
    }

    /**
     * D343 FRR.1: the sheet's components as exam id lists. An exam-group part is the sheet's class exam in that group; a part of several
     * (continuous) groups is their mean, or the best n. A part of weight 0 is left out. A group without this class's exam -> 422.
     * @return list<array{exams: list<int>, k: int|null, avg: bool, w: float}>
     */
    public function components(ResultSheet $sheet): array
    {
        $out = [];
        foreach ($sheet->rule['components'] as $c) {
            $w = (float) $c['weight'];
            if (isset($c['exam_group_id']) || isset($c['groups'])) {
                $groups = isset($c['groups']) ? array_map('intval', $c['groups']) : [(int) $c['exam_group_id']];
                $exams = array_map(fn ($g) => self::groupExam($g, (int) $sheet->program_id, $sheet->batch_id ? (int) $sheet->batch_id : null, $sheet->academic_year_id ? (int) $sheet->academic_year_id : null)
                    ?? throw new BusinessException('no class exam in the group', 'result_sheet_group_exam', 422), $groups);
                $avg = isset($c['groups']) && empty($c['best_of']);
                $item = ['exams' => $exams, 'k' => isset($c['groups']) && !$avg ? (int) $c['best_of'] : null, 'avg' => $avg, 'w' => $w];
            } else {
                $item = ['exams' => isset($c['of']) ? array_map('intval', $c['of']) : [(int) $c['exam_id']], 'k' => isset($c['of']) ? (int) $c['best_of'] : null, 'avg' => false, 'w' => $w];
            }
            if ($w > 0) $out[] = $item;
        }
        return $out;
    }

    /** D343 FRR.1: the class's exam in an exam group (the batch's own, else the whole class's); D397 BRD.2: of the result's academic year first */
    public static function groupExam(int $group, int $program, ?int $batch, ?int $year = null): ?int
    {
        $id = Exam::where('exam_group_id', $group)->where('program_id', $program)
            ->where(fn ($q) => $q->whereNull('batch_id')->when($batch, fn ($w) => $w->orWhere('batch_id', $batch)))
            ->when($year, fn ($q) => $q->orderByRaw('CASE WHEN academic_year_id = ? THEN 0 WHEN academic_year_id IS NULL THEN 1 ELSE 2 END', [$year]))->orderBy('id')->value('id');
        return $id === null ? null : (int) $id;
    }

    /** index (among the kept components) of the last main-kind exam-group component, or null */
    private function lastMain(array $components): ?int
    {
        $kept = array_values(array_filter($components, fn ($c) => (float) $c['weight'] > 0));
        $kinds = ExamGroup::whereIn('id', array_filter(array_map(fn ($c) => $c['exam_group_id'] ?? null, $kept)))->pluck('kind', 'id')->all();
        $found = null;
        foreach ($kept as $i => $c) if (isset($c['exam_group_id']) && ($kinds[(int) $c['exam_group_id']] ?? 'main') === 'main') $found = $i;
        return $found;
    }

    private function rank(array &$rows, ?int $batch, string $key, bool $byTie = false): void
    {
        $passed = array_filter($rows, fn ($r) => $r['is_pass'] && ($batch === null || $r['batch'] === $batch));
        uasort($passed, fn ($a, $b) => $byTie ? [$b['total_percentage'], $b['tie'], $a['roll']] <=> [$a['total_percentage'], $a['tie'], $b['roll']] : $b['total_percentage'] <=> $a['total_percentage']);
        $rank = 0; $i = 0; $last = null;
        foreach ($passed as $sid => $r) {
            $i++;
            if ($byTie || $r['total_percentage'] !== $last) { $rank = $i; $last = $r['total_percentage']; }   // D343: last_main_then_roll gives every student their own place
            $rows[$sid][$key] = $rank;
        }
    }
}
