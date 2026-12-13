<?php

namespace Tests\Feature\Exams;

use App\Models\Program;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D297 (4) EXG.2 / D298 EXG.4: a teacher builds exams in every class and subject; editing groups and publishing stay admin
class ExamTeacherScopeTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_teacher_builds_exams_in_every_class_but_not_group_edit_or_publish(): void
    {
        $s = $this->school('exgt');                                              // karim teaches only বাংলা of Class 10
        $nine = Tenancy::as($s['i'], fn () => Program::create(['name' => 'Class 9']));
        $t = $s['karimUser'];

        $g = $this->api('POST', $s['host'], 'exam-groups', $t, ['name' => 'ক্লাস টেস্ট', 'academic_year' => 2026, 'program_ids' => [$s['p']->id, $nine->id]])->assertCreated()->json('data.id');
        $this->api('PUT', $s['host'], "exam-groups/{$g}", $t, ['name' => 'Y', 'academic_year' => 2026])->assertForbidden();   // editing a group stays admin / staff
        $this->api('DELETE', $s['host'], "exam-groups/{$g}", $t)->assertForbidden();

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

        // publishing, deleting and the merit list stay admin
        $this->api('POST', $s['host'], "exams/{$exam}/publish", $t)->assertForbidden();
        $this->api('DELETE', $s['host'], "exams/{$exam}", $t)->assertForbidden();
        $this->api('GET', $s['host'], "exams/{$exam}/merit-list", $t)->assertForbidden();
    }
}
