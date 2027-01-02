<?php

namespace Tests\Feature\Academic;

use App\Models\{AcademicGroup, Batch, Enrollment, Exam, ExamSubject, Program, Result, Student, Subject, SubjectGroup};
use App\Services\{EnrollmentService, ExamService};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D308 SGRP.1: one subject in several groups - the form saves them, the class's subject list for a group, the exam sitters,
// the merit list full marks and the optional subject all follow the subject's group list; no group = every group.
class SubjectGroupsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_subject_in_two_of_three_groups(): void
    {
        Queue::fake();
        $this->travelTo('2026-11-10 10:00:00');
        $i = $this->makeInstitution('sgschool', 'school');
        $admin = $this->makeUser($i, 'admin');
        $host = $this->hostOf($i);
        $s = Tenancy::as($i, function () {
            $ten = Program::create(['name' => '১০ম', 'has_groups' => true]);
            [$sci, $bus, $hum] = [AcademicGroup::create(['name' => 'বিজ্ঞান']), AcademicGroup::create(['name' => 'ব্যবসায়']), AcademicGroup::create(['name' => 'মানবিক'])];
            $st = [];
            foreach ([$sci, $bus, $hum] as $n => $g) {
                $b = Batch::create(['program_id' => $ten->id, 'group_id' => $g->id, 'name' => 'ক']);
                $st[] = $x = Student::create(['student_id' => 'S-' . $n, 'guardian_phone' => '0171111111' . $n]);
                app(EnrollmentService::class)->enroll($x, $b, ['enrolled_at' => '2026-01-05']);
            }
            return compact('ten', 'sci', 'bus', 'hum', 'st');
        });

        // a common subject and one subject in science + business; a class without groups refuses groups
        $bangla = $this->api('POST', $host, 'subjects', $admin, ['program_id' => $s['ten']->id, 'name' => 'বাংলা', 'full_marks' => 100, 'pass_marks' => 33])->assertCreated()->json('data');
        $this->assertSame([], $bangla['group_ids']);
        $math = $this->api('POST', $host, 'subjects', $admin, ['program_id' => $s['ten']->id, 'name' => 'উচ্চতর গণিত', 'full_marks' => 100, 'pass_marks' => 33,
            'group_ids' => [$s['sci']->id, $s['bus']->id]])->assertCreated()->json('data');
        $this->assertSame([$s['sci']->id, $s['bus']->id], $math['group_ids']);
        $this->assertNull($math['group_id'], 'several groups: the old single column is empty');
        $plain = Tenancy::as($i, fn () => Program::create(['name' => '৮ম']));
        $this->api('POST', $host, 'subjects', $admin, ['program_id' => $plain->id, 'name' => 'X', 'group_ids' => [$s['sci']->id]])->assertStatus(422);

        // the class's subjects for a group
        $names = fn ($g) => collect($this->api('GET', $host, "subjects?program_id={$s['ten']->id}&group_id={$g}", $admin)->json('data'))->pluck('name')->sort()->values()->all();
        $this->assertSame(['উচ্চতর গণিত', 'বাংলা'], $names($s['bus']->id));
        $this->assertSame(['বাংলা'], $names($s['hum']->id));

        // edit: only science; an older client's single group_id still works
        $this->api('PUT', $host, "subjects/{$math['id']}", $admin, ['group_ids' => [$s['sci']->id]])->assertOk()->assertJsonPath('data.group_id', $s['sci']->id);
        $this->api('PUT', $host, "subjects/{$math['id']}", $admin, ['group_id' => $s['bus']->id])->assertOk()->assertJsonPath('data.group_ids', [$s['bus']->id]);
        $this->api('PUT', $host, "subjects/{$math['id']}", $admin, ['group_ids' => [$s['sci']->id, $s['bus']->id]])->assertOk();
        $this->api('PUT', $host, "subjects/{$math['id']}", $admin, ['name' => 'উচ্চতর গণিত'])->assertOk()->assertJsonCount(2, 'data.group_ids');   // not sent = kept

        // the exam: science and business sit higher maths, humanities does not; the full marks follow each group
        Tenancy::as($i, function () use ($s, $bangla, $math) {
            $exam = Exam::create(['name' => 'Test', 'program_id' => $s['ten']->id, 'academic_year' => 2026, 'exam_type' => 'term']);
            foreach ([$bangla['id'], $math['id']] as $sid) ExamSubject::firstOrCreate(['exam_id' => $exam->id, 'subject_id' => $sid], ['full_marks' => 100, 'pass_marks' => 33]);
            $svc = app(ExamService::class);
            $es = ExamSubject::where('exam_id', $exam->id)->where('subject_id', $math['id'])->with('subject.groupLinks')->first();
            $this->assertSame([$s['st'][0]->id, $s['st'][1]->id], $svc->sitters($exam, $es)->pluck('student_id')->sort()->values()->all());
            foreach ($s['st'] as $st) Result::create(['exam_id' => $exam->id, 'student_id' => $st->id, 'subject_id' => $bangla['id'], 'marks_obtained' => 50]);
            $this->assertEquals(200, $svc->meritList($exam, null, $s['bus']->id)['full_marks']);
            $this->assertEquals(100, $svc->meritList($exam, null, $s['hum']->id)['full_marks']);
            $this->assertSame(['বাংলা'], collect($svc->sheet($exam, $s['st'][2], false)['subjects'])->pluck('subject')->values()->all());
        });

        // an optional subject of science + business may be chosen in business, not in humanities
        $opt = $this->api('POST', $host, 'subjects', $admin, ['program_id' => $s['ten']->id, 'name' => 'কৃষি', 'is_optional' => true, 'group_ids' => [$s['sci']->id, $s['bus']->id]])->json('data');
        $eid = fn ($n) => Tenancy::as($i, fn () => Enrollment::where('student_id', $s['st'][$n]->id)->value('id'));
        $this->api('PUT', $host, 'enrollments/' . $eid(1), $admin, ['optional_subject_id' => $opt['id']])->assertOk();
        $this->api('PUT', $host, 'enrollments/' . $eid(2), $admin, ['optional_subject_id' => $opt['id']])->assertStatus(422);
        $this->assertSame(4, Tenancy::as($i, fn () => SubjectGroup::count()));
    }
}
