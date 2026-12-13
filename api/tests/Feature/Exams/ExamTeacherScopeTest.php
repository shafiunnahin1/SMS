<?php

namespace Tests\Feature\Exams;

use App\Models\{BatchTeacher, Program, Subject, Teacher};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D297 (4) EXG.2: a teacher builds exams only for the classes and subjects they teach; admin for every class
class ExamTeacherScopeTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_teacher_builds_exams_only_in_own_class_and_subjects(): void
    {
        $s = $this->school('exgt');                                              // karim teaches বাংলা of Class 10 (subjects.teacher_id)
        $nine = Tenancy::as($s['i'], fn () => Program::create(['name' => 'Class 9']));
        $t = $s['karimUser'];

        $g = $this->api('POST', $s['host'], 'exam-groups', $t, ['name' => 'ক্লাস টেস্ট', 'academic_year' => 2026, 'program_ids' => [$s['p']->id]])->assertCreated()->json('data.id');
        $this->api('POST', $s['host'], 'exam-groups', $t, ['name' => 'X', 'academic_year' => 2026, 'program_ids' => [$nine->id]])->assertForbidden();
        $this->api('PUT', $s['host'], "exam-groups/{$g}", $t, ['name' => 'Y', 'academic_year' => 2026])->assertForbidden();   // editing a group stays admin / staff

        // own class: the exam gets only the teacher's own subjects; another class or another subject is 403
        $exam = $this->api('POST', $s['host'], 'exams', $t, ['name' => 'CT 1', 'program_id' => $s['p']->id, 'academic_year' => 2026, 'exam_group_id' => $g])->assertCreated()->json('data.id');
        $this->assertSame([$s['bangla']->id], collect($this->api('GET', $s['host'], "exams/{$exam}/subjects", $t)->assertOk()->json('data'))->pluck('subject_id')->all());
        $this->api('POST', $s['host'], 'exams', $t, ['name' => 'CT 2', 'program_id' => $s['p']->id, 'academic_year' => 2026, 'subject_ids' => [$s['physics']->id]])->assertForbidden();
        $this->api('POST', $s['host'], 'exams', $t, ['name' => 'CT 3', 'program_id' => $nine->id, 'academic_year' => 2026])->assertForbidden();
        $this->api('PUT', $s['host'], "exams/{$exam}/subjects", $t, ['subjects' => [['subject_id' => $s['physics']->id, 'full_marks' => 20, 'pass_marks' => 7]]])->assertForbidden();
        $this->api('PUT', $s['host'], "exams/{$exam}/subjects", $t, ['subjects' => [['subject_id' => $s['bangla']->id, 'full_marks' => 20, 'pass_marks' => 7,
            'components' => [['key' => 'part1', 'label' => 'শূন্যস্থান', 'full' => 20, 'pass' => 7]]]]])->assertOk();

        // a class the teacher does not teach is not visible; the admin sees and does everything
        $adminExam = $this->api('POST', $s['host'], 'exams', $s['admin'], ['name' => 'Class 9 test', 'program_id' => $nine->id, 'academic_year' => 2026])->assertCreated()->json('data.id');
        $this->assertSame(['CT 1'], collect($this->api('GET', $s['host'], 'exams', $t)->assertOk()->json('data'))->pluck('name')->all());
        $this->api('GET', $s['host'], "exams/{$adminExam}", $t)->assertForbidden();
        $this->api('POST', $s['host'], "exams/{$exam}/publish", $t)->assertForbidden();   // publishing stays admin

        // a section assignment for all subjects (subject 0) opens that class too
        Tenancy::as($s['i'], function () use ($s, $nine) {
            $b = \App\Models\Batch::create(['program_id' => $nine->id, 'name' => 'A']);
            Subject::create(['program_id' => $nine->id, 'name' => 'গণিত', 'full_marks' => 100, 'pass_marks' => 33]);
            BatchTeacher::create(['batch_id' => $b->id, 'teacher_id' => Teacher::where('user_id', $s['karimUser']->id)->value('id'), 'subject_id' => 0]);
        });
        $this->api('GET', $s['host'], "exams/{$adminExam}", $t)->assertOk();
        $this->api('GET', $s['host'], "exams/{$exam}", $s['otherUser'])->assertForbidden();   // a teacher with no subject
    }
}
