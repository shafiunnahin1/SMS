<?php

namespace Tests\Feature\Exams;

use App\Models\Program;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D297 (4) EXG.2 / D298 EXG.4 / D299 EXG.5: a teacher does every exam task in every class (group edit, publish, delete, merit, result SMS)
class ExamTeacherScopeTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_teacher_does_every_exam_task_in_every_class(): void
    {
        $s = $this->school('exgt');                                              // karim teaches only বাংলা of Class 10
        $nine = Tenancy::as($s['i'], fn () => Program::create(['name' => 'Class 9']));
        $t = $s['karimUser'];

        $g = $this->api('POST', $s['host'], 'exam-groups', $t, ['name' => 'ক্লাস টেস্ট', 'academic_year' => 2026, 'program_ids' => [$s['p']->id, $nine->id]])->assertCreated()->json('data.id');
        $this->api('PUT', $s['host'], "exam-groups/{$g}", $t, ['name' => 'Y', 'academic_year' => 2026, 'program_ids' => [$s['p']->id, $nine->id]])->assertOk()->assertJsonPath('data.name', 'Y');   // D299

        // without a choice the exam takes every subject of the class, the teacher's or not
        $exam = $this->api('POST', $s['host'], 'exams', $t, ['name' => 'CT 1', 'program_id' => $s['p']->id, 'academic_year' => 2026, 'exam_group_id' => $g])->assertCreated()->json('data.id');
        $this->assertEqualsCanonicalizing([$s['bangla']->id, $s['physics']->id], collect($this->api('GET', $s['host'], "exams/{$exam}/subjects", $t)->assertOk()->json('data'))->pluck('subject_id')->all());
        $this->api('PUT', $s['host'], "exams/{$exam}/subjects", $t, ['subjects' => [['subject_id' => $s['physics']->id, 'full_marks' => 20, 'pass_marks' => 7,
            'components' => [['key' => 'part1', 'label' => 'শূন্যস্থান', 'full' => 20, 'pass' => 7]]]]])->assertOk();
        $this->api('DELETE', $s['host'], "exams/{$exam}/subjects/{$s['bangla']->id}", $t)->assertOk();

        // another class the teacher does not teach: allowed too; the list shows both
        $nineExam = $this->api('POST', $s['host'], 'exams', $s['otherUser'], ['name' => 'Class 9 test', 'program_id' => $nine->id, 'academic_year' => 2026, 'exam_group_id' => $g])->assertCreated()->json('data.id');
        $this->assertEqualsCanonicalizing(['CT 1', 'Class 9 test'], collect($this->api('GET', $s['host'], 'exams', $t)->assertOk()->json('data'))->pluck('name')->all());
        $this->api('GET', $s['host'], "exams/{$nineExam}", $t)->assertOk();

        // D299: the merit list, result SMS report, deleting an exam and publishing - the teacher too; a group with exams still is not deleted
        $this->api('GET', $s['host'], "exams/{$exam}/merit-list", $t)->assertOk();
        $this->api('GET', $s['host'], "exams/{$exam}/result-sms", $t)->assertOk();
        $this->api('DELETE', $s['host'], "exams/{$nineExam}", $t)->assertOk();
        $this->api('POST', $s['host'], 'results/bulk', $t, ['exam_id' => $exam, 'subject_id' => $s['physics']->id,
            'rows' => [['student_id' => $s['mine']->id, 'components' => ['part1' => 15]]]])->assertOk();   // a mark first (publishing needs marks)
        $this->api('POST', $s['host'], "exams/{$exam}/publish", $t)->assertOk()->assertJsonPath('data.status', 'published');
        $this->api('DELETE', $s['host'], "exam-groups/{$g}", $t)->assertStatus(422)->assertJsonPath('error', 'exam_group_in_use');
        $this->api('GET', $s['host'], 'exams', $s['parent'])->assertForbidden();   // a parent still is not let in
    }
}
