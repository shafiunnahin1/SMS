<?php

namespace Tests\Feature\Exams;

use App\Models\{Exam, ExamGroup, Program, Result};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D343 FRR.1: result sheet parts by exam group (the class's own exam in the group), continuous groups (mean, weight 0 left out),
// max_fail_subjects, tie_rule last_main_then_roll, and copying a group-based sheet to another class of the same year.
class FinalResultRulesTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    private function group(array $s, string $name, string $kind, int $exam): int
    {
        return Tenancy::as($s['i'], function () use ($name, $kind, $exam) {
            $g = ExamGroup::create(['name' => $name, 'academic_year' => 2026, 'kind' => $kind]);
            Exam::whereKey($exam)->update(['exam_group_id' => $g->id]);
            return $g->id;
        });
    }

    /** @param array<string, array{0: float|null, 1: float|null}> $marks key => [bangla, physics], null = absent */
    private function marks(array $s, int $exam, array $marks): void
    {
        Tenancy::as($s['i'], function () use ($s, $exam, $marks) {
            foreach ($marks as $k => [$bn, $ph]) {
                foreach ([[$s['bangla']->id, $bn], [$s['physics']->id, $ph]] as [$subject, $p]) {
                    Result::create(['exam_id' => $exam, 'student_id' => $s[$k]->id, 'subject_id' => $subject, 'marks_obtained' => $p, 'percentage' => $p,
                        'is_absent' => $p === null, 'is_pass' => $p !== null && $p >= 33]);
                }
            }
        });
    }

    private function rule(array $components, array $extra = []): array
    {
        return array_replace(['components' => $components, 'absent_policy' => 'zero', 'missing_subject_policy' => 'error', 'pass_rule' => 'every_subject', 'pass_percent' => 33], $extra);
    }

    private function results(array $s, array $rule, string $name): array
    {
        $id = $this->api('POST', $s['host'], 'result-sheets', $s['admin'], ['program_id' => $s['p']->id, 'name' => $name, 'rule' => $rule])->assertCreated()->json('data.id');
        $this->api('POST', $s['host'], "result-sheets/{$id}/compute", $s['admin'])->assertOk();
        return collect($this->api('GET', $s['host'], "result-sheets/{$id}/preview", $s['admin'])->assertOk()->json('data.results'))->keyBy('student_id')->all();
    }

    public function test_group_parts_continuous_mean_max_fail_tie_rule_and_copy(): void
    {
        $s = $this->school('frr1');
        $h = $s['host'];
        [$half, $final, $ct1, $ct2] = [$this->exam($s, 'Half'), $this->exam($s, 'Final'), $this->exam($s, 'CT 1'), $this->exam($s, 'CT 2')];
        $gHalf = $this->group($s, 'Half yearly', 'main', $half);
        $gFinal = $this->group($s, 'Annual', 'main', $final);
        $gCt1 = $this->group($s, 'Class test 1', 'continuous', $ct1);
        $gCt2 = $this->group($s, 'Class test 2', 'continuous', $ct2);
        $gEmpty = Tenancy::as($s['i'], fn () => ExamGroup::create(['name' => 'No exam', 'academic_year' => 2026])->id);
        $this->marks($s, $half, ['mine' => [60, 60], 'other' => [70, 70], 'sister' => [90, 20]]);
        $this->marks($s, $final, ['mine' => [80, 40], 'other' => [50, 50], 'sister' => [90, 20]]);
        $this->marks($s, $ct1, ['mine' => [40, 40], 'other' => [50, 50], 'sister' => [50, 50]]);
        $this->marks($s, $ct2, ['mine' => [80, null], 'other' => [50, 50], 'sister' => [50, 50]]);

        // a group without this class's exam, a 0 weight on an exam part, two kinds in one part -> 422
        $bad = fn (array $c) => $this->api('POST', $h, 'result-sheets', $s['admin'], ['program_id' => $s['p']->id, 'name' => 'x', 'rule' => $this->rule($c)])->assertStatus(422);
        $bad([['exam_group_id' => $gEmpty, 'weight' => 100]]);
        $bad([['exam_id' => $half, 'weight' => 0], ['exam_group_id' => $gFinal, 'weight' => 100]]);
        $bad([['exam_id' => $half, 'exam_group_id' => $gHalf, 'weight' => 100]]);

        // half 50 + annual 50 by group, the continuous part weight 0 is left out: mine 70/50 -> 60, other 60/60 -> 60, sister physics 20 fails
        $parts = [['exam_group_id' => $gHalf, 'weight' => 50], ['exam_group_id' => $gFinal, 'weight' => 50], ['groups' => [$gCt1, $gCt2], 'weight' => 0]];
        $r = $this->results($s, $this->rule($parts), 'Shared');
        $this->assertEquals([60.0, 60.0], [(float) $r[$s['mine']->id]['total_percentage'], (float) $r[$s['other']->id]['total_percentage']]);
        $this->assertSame([1, 1], [$r[$s['mine']->id]['position_program'], $r[$s['other']->id]['position_program']]);   // shared: equal totals share the place
        $this->assertCount(2, $r[$s['mine']->id]['details'][0]['components']);
        $this->assertSame([false, null], [$r[$s['sister']->id]['is_pass'], $r[$s['sister']->id]['position_program']]);

        // last main group then roll: mine has more in the annual (60 vs 50) -> first; max_fail_subjects 1: sister passes with an F in physics
        $r = $this->results($s, $this->rule($parts, ['tie_rule' => 'last_main_then_roll', 'max_fail_subjects' => 1]), 'Tie');
        $this->assertSame([1, 2, 3], [$r[$s['mine']->id]['position_program'], $r[$s['other']->id]['position_program'], $r[$s['sister']->id]['position_program']]);
        $this->assertTrue($r[$s['sister']->id]['is_pass']);
        $this->assertSame('F', collect($r[$s['sister']->id]['details'])->firstWhere('subject_id', $s['physics']->id)['grade']);

        // the mean of the continuous groups; absent counts 0: mine bangla (40+80)/2 = 60, physics (40+0)/2 = 20
        $r = $this->results($s, $this->rule([['groups' => [$gCt1, $gCt2], 'weight' => 100]]), 'CT');
        $d = collect($r[$s['mine']->id]['details'])->keyBy('subject_id');
        $this->assertEquals([60.0, 20.0], [$d[$s['bangla']->id]['weighted'], $d[$s['physics']->id]['weighted']]);

        // copy to another class: needs that class's exams in the groups; once only; an exam-based sheet is not copied
        $src = $this->api('POST', $h, 'result-sheets', $s['admin'], ['program_id' => $s['p']->id, 'name' => 'Annual rule', 'rule' => $this->rule($parts)])->assertCreated()->json('data.id');
        $p9 = Tenancy::as($s['i'], fn () => Program::create(['name' => 'Class 9'])->id);
        $this->api('POST', $h, "result-sheets/{$src}/copy", $s['admin'], ['program_id' => $p9])->assertStatus(422)->assertJsonPath('error', 'result_sheet_group_exam');
        foreach ([$gHalf, $gFinal, $gCt1, $gCt2] as $g) {
            $e = $this->api('POST', $h, 'exams', $s['admin'], ['name' => "C9 $g", 'program_id' => $p9, 'exam_type' => 'term', 'academic_year' => 2026])->assertCreated()->json('data.id');
            Tenancy::as($s['i'], fn () => Exam::whereKey($e)->update(['exam_group_id' => $g]));
        }
        $this->api('POST', $h, "result-sheets/{$src}/copy", $s['admin'], ['program_id' => $p9])->assertCreated()
            ->assertJsonPath('data.program_id', $p9)->assertJsonPath('data.status', 'draft')->assertJsonPath('data.rule.components.0.exam_group_id', $gHalf);
        $this->api('POST', $h, "result-sheets/{$src}/copy", $s['admin'], ['program_id' => $p9])->assertStatus(422)->assertJsonPath('error', 'result_sheet_copy_exists');
        $byExam = $this->api('POST', $h, 'result-sheets', $s['admin'], ['program_id' => $s['p']->id, 'name' => 'Old', 'rule' => $this->rule([['exam_id' => $half, 'weight' => 100]])])->json('data.id');
        $this->api('POST', $h, "result-sheets/{$byExam}/copy", $s['admin'], ['program_id' => $p9])->assertStatus(422)->assertJsonPath('error', 'result_sheet_copy_exam_parts');
        $this->api('POST', $h, "result-sheets/{$src}/copy", $s['karimUser'], ['program_id' => $p9])->assertForbidden();
    }
}
