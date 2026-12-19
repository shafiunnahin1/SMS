<?php

namespace Tests\Feature\Exams;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D341 EXF.4: the page adds a subject to a class exam and links a final paper (the existing D158 calls); the subject then takes the paper's
// full marks and kinds; a draft paper is refused and the just-added subject can be removed again (no marks)
class ExamSubjectFromPaperTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_a_subject_added_from_a_paper_takes_its_marks_and_kinds(): void
    {
        $s = $this->school('exf4');
        $exam = $this->exam($s);
        $this->api('DELETE', $s['host'], "exams/{$exam}/subjects/{$s['physics']->id}", $s['admin'])->assertOk();   // start without it

        $this->api('PUT', $s['host'], "exams/{$exam}/subjects", $s['admin'], ['subjects' => [['subject_id' => $s['physics']->id, 'full_marks' => 100, 'pass_marks' => 33, 'components' => null]]])->assertOk();
        $rows = $this->api('PUT', $s['host'], "exams/{$exam}/subjects/{$s['physics']->id}/paper", $s['admin'], ['qb_paper_id' => $this->paper($s)])->assertOk()->json('data');
        $physics = collect($rows)->firstWhere('subject_id', $s['physics']->id);
        $this->assertSame(['mcq', 'cq', 'short'], array_column($physics['components'], 'key'));
        $this->assertEquals(100, (float) $physics['full_marks']);
        $this->assertCount(1, $physics['papers']);

        // a draft paper: the link is refused and the page takes the new subject off again
        $this->api('DELETE', $s['host'], "exams/{$exam}/subjects/{$s['physics']->id}", $s['admin'])->assertOk();
        $this->api('PUT', $s['host'], "exams/{$exam}/subjects", $s['admin'], ['subjects' => [['subject_id' => $s['physics']->id, 'full_marks' => 100, 'pass_marks' => 33, 'components' => null]]])->assertOk();
        $this->api('PUT', $s['host'], "exams/{$exam}/subjects/{$s['physics']->id}/paper", $s['admin'], ['qb_paper_id' => $this->paper($s, 'draft')])
            ->assertStatus(422)->assertJsonPath('error', 'exam_paper_not_final');
        $this->api('DELETE', $s['host'], "exams/{$exam}/subjects/{$s['physics']->id}", $s['admin'])->assertOk();
        $this->assertNotContains($s['physics']->id, collect($this->api('GET', $s['host'], "exams/{$exam}/subjects", $s['admin'])->json('data'))->pluck('subject_id')->all());
    }
}
