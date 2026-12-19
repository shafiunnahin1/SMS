<?php

namespace Tests\Feature\Exams;

use App\Models\{ExamSubject, Institution, Result};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D338 EXF.1: any number of question kinds per subject (the 8 standard ones and the institution's own); own kinds are remembered in
// institutions.settings and can be taken off the list; kinds and marks change after marks too (re-graded, a mark over its new full is
// refused); the subjects list carries each subject's progress; another institution's exam is 404.
class ExamPartKindsTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    private function parts(array $list): array
    {
        return array_map(fn ($k) => ['key' => $k[0], 'label' => $k[1], 'full' => $k[2], 'pass' => $k[3]], $list);
    }

    public function test_many_kinds_and_own_kinds_are_remembered_and_can_be_forgotten(): void
    {
        $s = $this->school('pk1');
        $id = $this->exam($s);
        $twelve = [];
        foreach (['mcq', 'short', 'knowledge', 'comprehension', 'application', 'higher', 'cq', 'practical'] as $k) $twelve[] = [$k, $k, 10, 3];
        foreach (['মৌখিক', 'হাতের লেখা', 'প্রজেক্ট', 'উপস্থিতি'] as $n => $label) $twelve[] = ['part' . ($n + 9), $label, 5, 1];
        $this->api('PUT', $s['host'], "exams/{$id}/subjects", $s['admin'], ['subjects' => [['subject_id' => $s['bangla']->id, 'full_marks' => 100, 'pass_marks' => 33,
            'components' => $this->parts($twelve)]]])->assertOk();
        $this->assertCount(12, Tenancy::as($s['i'], fn () => ExamSubject::where('exam_id', $id)->where('subject_id', $s['bangla']->id)->first()->components));

        $kinds = $this->api('GET', $s['host'], 'exams/part-kinds', $s['admin'])->assertOk()->json('data.kinds');
        $this->assertSame(['লিখিত', 'মৌখিক', 'হাতের লেখা', 'প্রজেক্ট', 'উপস্থিতি'], $kinds, 'only the own kinds (physics\' written part too), not the 8 standard ones');
        $this->api('GET', $s['host'], 'exams/part-kinds', $s['karimUser'])->assertOk()->assertJsonPath('data.kinds.1', 'মৌখিক');

        $this->api('DELETE', $s['host'], 'exams/part-kinds', $s['admin'], ['name' => 'মৌখিক'])->assertOk()->assertJsonPath('data.kinds', ['লিখিত', 'হাতের লেখা', 'প্রজেক্ট', 'উপস্থিতি']);
        $labels = Tenancy::as($s['i'], fn () => array_column(ExamSubject::where('exam_id', $id)->where('subject_id', $s['bangla']->id)->first()->components, 'label'));
        $this->assertContains('মৌখিক', $labels, 'a subject that used a forgotten kind keeps it');

        // the same key twice is refused
        $this->api('PUT', $s['host'], "exams/{$id}/subjects", $s['admin'], ['subjects' => [['subject_id' => $s['bangla']->id, 'full_marks' => 20, 'pass_marks' => 6,
            'components' => $this->parts([['mcq', 'MCQ', 10, 3], ['mcq', 'MCQ', 10, 3]])]]])->assertStatus(422);

        // another institution has its own list
        $o = $this->school('pk2');
        $this->assertSame([], $this->api('GET', $o['host'], 'exams/part-kinds', $o['admin'])->assertOk()->json('data.kinds'));
        $this->assertSame(['লিখিত', 'হাতের লেখা', 'প্রজেক্ট', 'উপস্থিতি'], Institution::find($s['i']->id)->settings['exam_part_kinds']);
    }

    public function test_kinds_change_after_marks_are_regraded_and_the_progress_counts(): void
    {
        $s = $this->school('pk3');
        $id = $this->exam($s);
        $physics = $s['physics']->id;
        $row = fn ($c) => ['subjects' => [['subject_id' => $physics, 'full_marks' => array_sum(array_column($c, 2)), 'pass_marks' => 33, 'components' => $this->parts($c)]]];

        $progress = fn () => collect($this->api('GET', $s['host'], "exams/{$id}/subjects", $s['admin'])->assertOk()->json('data'))->firstWhere('subject_id', $physics)['progress'];
        $this->assertSame(['entered' => 0, 'total' => 3], $progress());
        $this->api('POST', $s['host'], 'results/bulk', $s['admin'], ['exam_id' => $id, 'subject_id' => $physics,
            'rows' => [['student_id' => $s['mine']->id, 'components' => ['written' => 50, 'mcq' => 30]]]])->assertOk()->assertJsonPath('data.0.marks_obtained', '80.00');
        $this->assertSame(['entered' => 1, 'total' => 3], $progress());

        // a kind added after marks starts empty (0 counted); the total follows
        $this->api('PUT', $s['host'], "exams/{$id}/subjects", $s['admin'], $row([['written', 'লিখিত', 60, 20], ['mcq', 'MCQ', 40, 10], ['practical', 'ব্যবহারিক', 25, 0]]))->assertOk();
        $this->assertSame(['80.00', '64.00'], Tenancy::as($s['i'], fn () => [Result::first()->marks_obtained, Result::first()->percentage]));
        // a removed kind no longer counts
        $this->api('PUT', $s['host'], "exams/{$id}/subjects", $s['admin'], $row([['written', 'লিখিত', 60, 20], ['practical', 'ব্যবহারিক', 25, 0]]))->assertOk();
        $this->assertSame('50.00', Tenancy::as($s['i'], fn () => Result::first()->marks_obtained));
        // a saved mark over its new full mark: refused, nothing changes
        $this->api('PUT', $s['host'], "exams/{$id}/subjects", $s['admin'], $row([['written', 'লিখিত', 40, 20], ['practical', 'ব্যবহারিক', 25, 0]]))->assertStatus(422);
        $this->assertSame('85.00', Tenancy::as($s['i'], fn () => ExamSubject::where('exam_id', $id)->where('subject_id', $physics)->value('full_marks')));

        // marks saved as one number cannot be split into new parts
        $this->api('POST', $s['host'], 'results/bulk', $s['admin'], ['exam_id' => $id, 'subject_id' => $s['bangla']->id,
            'rows' => [['student_id' => $s['mine']->id, 'marks_obtained' => 70]]])->assertOk();
        $this->api('PUT', $s['host'], "exams/{$id}/subjects", $s['admin'], ['subjects' => [['subject_id' => $s['bangla']->id, 'full_marks' => 100, 'pass_marks' => 33,
            'components' => $this->parts([['cq', 'সৃজনশীল', 70, 23], ['mcq', 'MCQ', 30, 10]])]]])->assertStatus(422)->assertJsonPath('error', 'parts_after_marks');

        // published: closed
        $this->api('POST', $s['host'], "exams/{$id}/publish", $s['admin'])->assertOk();
        $this->api('PUT', $s['host'], "exams/{$id}/subjects", $s['admin'], $row([['written', 'লিখিত', 60, 20], ['practical', 'ব্যবহারিক', 40, 0]]))
            ->assertStatus(422)->assertJsonPath('error', 'exam_published');

        $o = $this->school('pk4');
        $this->api('GET', $o['host'], "exams/{$id}/subjects", $o['admin'])->assertNotFound();
    }
}
