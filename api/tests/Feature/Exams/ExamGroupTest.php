<?php

namespace Tests\Feature\Exams;

use App\Models\{Exam, Program, Result};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D297 EXG.1: exam group -> classes -> exams (name, date, time, chosen subjects with parts incl. "other")
class ExamGroupTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_group_classes_and_exams_inside(): void
    {
        $s = $this->school('exg1');
        $nine = Tenancy::as($s['i'], fn () => Program::create(['name' => 'Class 9']));
        $g = $this->api('POST', $s['host'], 'exam-groups', $s['admin'], ['name' => 'সাপ্তাহিক পরীক্ষা', 'academic_year' => 2026, 'program_ids' => [$s['p']->id]])
            ->assertCreated()->json('data');
        $this->assertSame([$s['p']->id], collect($g['programs'])->pluck('id')->all());

        // a class outside the group is refused; inside, only the chosen subjects
        $this->api('POST', $s['host'], 'exams', $s['admin'], ['name' => 'Weekly 1', 'program_id' => $nine->id, 'academic_year' => 2026, 'exam_group_id' => $g['id']])
            ->assertStatus(422)->assertJsonPath('error', 'not_in_exam_group');
        $exam = $this->api('POST', $s['host'], 'exams', $s['admin'], ['name' => 'Weekly 1', 'program_id' => $s['p']->id, 'academic_year' => 2026,
            'exam_group_id' => $g['id'], 'start_date' => '2026-11-26', 'start_time' => '10:00', 'end_time' => '11:00', 'subject_ids' => [$s['bangla']->id]])
            ->assertCreated()->assertJsonPath('data.start_time', '10:00')->assertJsonPath('data.group.id', $g['id'])->json('data.id');
        $subjects = $this->api('GET', $s['host'], "exams/{$exam}/subjects", $s['admin'])->assertOk()->json('data');
        $this->assertSame([$s['bangla']->id], collect($subjects)->pluck('subject_id')->all(), 'only the chosen subject');

        // a subject with an own ("other") kind of question, own full / pass marks
        $this->api('PUT', $s['host'], "exams/{$exam}/subjects", $s['admin'], ['subjects' => [
            ['subject_id' => $s['bangla']->id, 'full_marks' => 50, 'pass_marks' => 17, 'components' => [
                ['key' => 'mcq', 'label' => 'বহুনির্বাচনী', 'full' => 30, 'pass' => 10], ['key' => 'part2', 'label' => 'শূন্যস্থান পূরণ', 'full' => 20, 'pass' => 7]]],
            ['subject_id' => $s['physics']->id, 'full_marks' => 25, 'pass_marks' => 8],
        ]])->assertOk();
        $this->assertCount(2, $this->api('GET', $s['host'], "exams/{$exam}/subjects", $s['admin'])->json('data'));

        // the group shows its exams; old exams stay outside any group
        $this->exam($s, 'Old exam');
        $show = $this->api('GET', $s['host'], "exam-groups/{$g['id']}", $s['admin'])->assertOk()->json('data');
        $this->assertSame(['Weekly 1'], collect($show['exams'])->pluck('name')->all());
        $this->assertSame(1, $this->api('GET', $s['host'], 'exam-groups', $s['admin'])->assertOk()->json('old_exams'));
        $this->assertSame(['Old exam'], collect($this->api('GET', $s['host'], 'exams?exam_group_id=none', $s['admin'])->json('data'))->pluck('name')->all());

        // a class with exams stays in the group; a group with exams is not deleted
        $this->api('PUT', $s['host'], "exam-groups/{$g['id']}", $s['admin'], ['name' => 'সাপ্তাহিক', 'academic_year' => 2026, 'program_ids' => [$nine->id]])
            ->assertStatus(422)->assertJsonPath('error', 'exam_class_in_use');
        $this->api('DELETE', $s['host'], "exam-groups/{$g['id']}", $s['admin'])->assertStatus(422)->assertJsonPath('error', 'exam_group_in_use');
    }

    public function test_remove_a_subject_only_without_marks(): void
    {
        $s = $this->school('exg2');
        $exam = $this->exam($s);
        Tenancy::as($s['i'], fn () => Result::create(['exam_id' => $exam, 'student_id' => $s['mine']->id, 'subject_id' => $s['bangla']->id, 'marks_obtained' => 50]));
        $this->api('DELETE', $s['host'], "exams/{$exam}/subjects/{$s['bangla']->id}", $s['admin'])->assertStatus(422)->assertJsonPath('error', 'subject_has_marks');
        $this->api('DELETE', $s['host'], "exams/{$exam}/subjects/{$s['physics']->id}", $s['admin'])->assertOk();
        $this->assertSame([$s['bangla']->id], Tenancy::as($s['i'], fn () => Exam::find($exam)->subjects()->pluck('subject_id')->all()));

        $other = $this->school('exg3');
        $this->api('DELETE', $other['host'], "exams/{$exam}/subjects/{$s['bangla']->id}", $other['admin'])->assertNotFound();
        $this->api('GET', $other['host'], 'exam-groups', $other['admin'])->assertOk()->assertJsonPath('old_exams', 0);
    }
}
