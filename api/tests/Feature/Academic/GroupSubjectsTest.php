<?php

namespace Tests\Feature\Academic;

use App\Models\{AcademicGroup, Enrollment, Exam, Program, Subject};
use App\Services\ExamService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D296 GRP.3: a subject may belong to one group; only that group sits it, and a 4th subject must fit the class and group
class GroupSubjectsTest extends TestCase
{
    use RefreshDatabase, ExamFixture, GroupedFixture;

    public function test_group_subjects_list_sit_and_sheet_by_group(): void
    {
        $s = $this->grouped('gsub');
        $names = fn ($g) => collect($this->api('GET', $s['host'], "subjects?program_id={$s['p']->id}&group_id={$g}", $s['admin'])->assertOk()->json('data'))->pluck('name')->sort()->values()->all();
        $this->assertSame(['পদার্থবিজ্ঞান', 'বাংলা'], $names($s['sci']));
        $this->assertSame(['বাংলা'], $names($s['hum']), 'a science subject is not offered to humanities');

        $exam = $this->exam($s);
        Tenancy::as($s['i'], function () use ($s, $exam) {
            $svc = app(ExamService::class);
            $e = Exam::find($exam);
            $physics = $svc->subjectsOf($e)->firstWhere('subject_id', $s['physics']->id);
            $sitting = $svc->sitters($e, $physics)->pluck('student_id')->all();
            $this->assertEqualsCanonicalizing([$s['mine']->id, $s['other']->id], $sitting, 'only the science section sits physics');
            $sheet = $svc->sheet($e, $s['sister'], false);
            $this->assertSame(100.0, (float) $sheet['total']['full_marks'], 'humanities full marks leave physics out');
            $this->assertNotContains($s['physics']->id, collect($sheet['subjects'])->pluck('subject_id')->all());
        });
    }

    public function test_group_subject_only_in_a_class_with_groups_and_the_4th_subject_must_fit(): void
    {
        $s = $this->grouped('gsub2');
        $eight = Tenancy::as($s['i'], fn () => Program::create(['name' => '৮ম', 'numeric_name' => 8]));
        $this->api('POST', $s['host'], 'subjects', $s['admin'], ['program_id' => $eight->id, 'name' => 'X', 'group_id' => $s['sci']])->assertStatus(422)->assertJsonValidationErrors('group_id');
        $bio = $this->api('POST', $s['host'], 'subjects', $s['admin'], ['program_id' => $s['p']->id, 'name' => 'জীববিজ্ঞান', 'is_optional' => true, 'group_id' => $s['sci']])->assertCreated()->json('data.id');
        $hum4 = $this->api('POST', $s['host'], 'subjects', $s['admin'], ['program_id' => $s['p']->id, 'name' => 'কৃষি', 'is_optional' => true, 'group_id' => $s['hum']])->assertCreated()->json('data.id');

        $eMine = Tenancy::as($s['i'], fn () => Enrollment::where('student_id', $s['mine']->id)->value('id'));
        $this->api('PUT', $s['host'], "enrollments/{$eMine}", $s['admin'], ['optional_subject_id' => $hum4])->assertStatus(422)->assertJsonValidationErrors('optional_subject_id');
        $this->api('PUT', $s['host'], "enrollments/{$eMine}", $s['admin'], ['optional_subject_id' => $s['bangla']->id])->assertStatus(422);   // not optional
        $this->api('PUT', $s['host'], "enrollments/{$eMine}", $s['admin'], ['optional_subject_id' => $bio])->assertOk()->assertJsonPath('data.optional_subject_id', $bio);
    }
}
