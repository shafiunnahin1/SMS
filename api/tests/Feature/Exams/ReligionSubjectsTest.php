<?php

namespace Tests\Feature\Exams;

use App\Models\{Batch, Exam, ExamSubject, Program, Result, ResultSheet, Student, Subject};
use App\Services\{EnrollmentService, ExamService};
use App\Services\Exams\FinalResultService;
use App\Support\{Religion, Tenancy};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D314 REL.1: a religion subject is taken only by students of that religion - subject and student religion keys, exam sitters,
// the mark-entry "religion not set" count, the sheet, the merit list full marks and the final result.
class ReligionSubjectsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_old_free_text_maps_to_keys(): void
    {
        $this->assertSame('islam', Religion::fromText(' ইসলাম ধর্ম '));
        $this->assertSame('islam', Religion::fromText('Muslim'));
        $this->assertSame('hindu', Religion::fromText('সনাতন'));
        $this->assertSame('buddhist', Religion::fromText('Buddhism'));
        $this->assertSame('christian', Religion::fromText('খ্রিস্টান'));
        $this->assertSame('other', Religion::fromText('other'));
        $this->assertNull(Religion::fromText('অন্যান্য কিছু'));
        $this->assertNull(Religion::fromText(null));
    }

    public function test_religion_subjects_follow_the_student(): void
    {
        Queue::fake();
        $this->travelTo('2026-12-13 10:00:00');
        $i = $this->makeInstitution('relschool', 'school');
        $admin = $this->makeUser($i, 'admin');
        $host = $this->hostOf($i);
        $s = Tenancy::as($i, function () {
            $p = Program::create(['name' => '৮ম']);
            $b = Batch::create(['program_id' => $p->id, 'name' => 'ক']);
            $st = [];
            foreach (['islam', 'hindu', null] as $n => $rel) {
                $st[] = $x = Student::create(['student_id' => 'R-' . $n, 'guardian_phone' => '0171111111' . $n, 'religion' => $rel]);
                app(EnrollmentService::class)->enroll($x, $b, ['enrolled_at' => '2026-01-05']);
            }
            return compact('p', 'b', 'st');
        });

        // the subject form: a religion key or nothing; the student profile: a key only
        $bangla = $this->api('POST', $host, 'subjects', $admin, ['program_id' => $s['p']->id, 'name' => 'বাংলা'])->assertCreated()->assertJsonPath('data.religion', null)->json('data');
        $isl = $this->api('POST', $host, 'subjects', $admin, ['program_id' => $s['p']->id, 'name' => 'ইসলাম শিক্ষা', 'code' => '111', 'religion' => 'islam'])->assertCreated()->assertJsonPath('data.religion', 'islam')->json('data');
        $hin = $this->api('POST', $host, 'subjects', $admin, ['program_id' => $s['p']->id, 'name' => 'হিন্দু ধর্ম শিক্ষা', 'code' => '112', 'religion' => 'hindu'])->assertCreated()->json('data');
        $this->api('POST', $host, 'subjects', $admin, ['program_id' => $s['p']->id, 'name' => 'X', 'religion' => 'other'])->assertStatus(422);
        $this->api('PUT', $host, "students/{$s['st'][2]->id}", $admin, ['religion' => 'ইসলাম'])->assertStatus(422);
        $this->api('PUT', $host, "students/{$s['st'][1]->id}", $admin, ['religion' => 'hindu'])->assertOk();

        $exam = Tenancy::as($i, function () use ($s, $bangla, $isl, $hin) {
            $exam = Exam::create(['name' => 'Term', 'program_id' => $s['p']->id, 'academic_year' => 2026, 'exam_type' => 'term']);
            foreach ([$bangla['id'], $isl['id'], $hin['id']] as $sid) ExamSubject::create(['exam_id' => $exam->id, 'subject_id' => $sid, 'full_marks' => 100, 'pass_marks' => 33]);
            return $exam;
        });

        // the mark entry of Islam: only the Muslim student; one student has no religion
        $entry = $this->api('GET', $host, "exams/{$exam->id}/subjects/{$isl['id']}/entry", $admin)->assertOk()->json('data');
        $this->assertSame([$s['st'][0]->id], collect($entry['rows'])->pluck('student_id')->all());
        $this->assertSame(['islam', 1], [$entry['subject']['religion'], $entry['subject']['religion_unset']]);
        $common = $this->api('GET', $host, "exams/{$exam->id}/subjects/{$bangla['id']}/entry", $admin)->json('data');
        $this->assertCount(3, $common['rows']);
        $this->assertSame(0, $common['subject']['religion_unset']);

        Tenancy::as($i, function () use ($s, $exam, $bangla, $isl, $hin) {
            $svc = app(ExamService::class);
            $es = fn ($id) => ExamSubject::where('exam_id', $exam->id)->where('subject_id', $id)->with('subject.groupLinks')->first();
            $this->assertSame([$s['st'][1]->id], $svc->sitters($exam, $es($hin['id']))->pluck('student_id')->all());
            // a Hindu student's mark in Islam is refused
            try {
                $svc->saveMarks($exam, $es($isl['id']), [['student_id' => $s['st'][1]->id, 'marks_obtained' => 50]], null);
                $this->fail('not_in_exam expected');
            } catch (\App\Exceptions\BusinessException $e) {
                $this->assertSame('not_in_exam', $e->errorCode);
            }
            $svc->saveMarks($exam, $es($bangla['id']), [['student_id' => $s['st'][0]->id, 'marks_obtained' => 70], ['student_id' => $s['st'][1]->id, 'marks_obtained' => 60], ['student_id' => $s['st'][2]->id, 'marks_obtained' => 40]], null);
            $svc->saveMarks($exam, $es($isl['id']), [['student_id' => $s['st'][0]->id, 'marks_obtained' => 80]], null);
            $svc->saveMarks($exam, $es($hin['id']), [['student_id' => $s['st'][1]->id, 'marks_obtained' => 90]], null);

            // the sheet: own religion only, so it completes
            $sheet = $svc->sheet($exam, $s['st'][0]->fresh(), false);
            $this->assertSame(['বাংলা', 'ইসলাম শিক্ষা'], collect($sheet['subjects'])->pluck('subject')->all());
            $this->assertSame([200.0, true], [$sheet['total']['full_marks'], $sheet['total']['is_pass']]);
            $this->assertSame(['বাংলা', 'হিন্দু ধর্ম শিক্ষা'], collect($svc->sheet($exam, $s['st'][1]->fresh(), false)['subjects'])->pluck('subject')->all());

            // the merit list: 200 full marks each
            $m = $svc->meritList($exam);
            $this->assertEquals(200, $m['full_marks']);
            $rows = collect($m['rows'])->keyBy('student_id');
            $this->assertEquals([75.0, 75.0], [$rows[$s['st'][0]->id]['percentage'], $rows[$s['st'][1]->id]['percentage']]);

            // the final result: the other religion's subject is not "missing"
            $rs = ResultSheet::create(['program_id' => $s['p']->id, 'name' => 'Final', 'rule' => ['components' => [['exam_id' => $exam->id, 'weight' => 100]],
                'absent_policy' => 'zero', 'missing_subject_policy' => 'error', 'pass_rule' => 'every_subject', 'pass_percent' => 33], 'status' => 'draft', 'version' => 1]);
            $out = app(FinalResultService::class)->compute($rs);
            $this->assertSame([], $out['missing']);
            $this->assertSame(3, $out['computed']);   // no religion: the common subjects only
        });
    }
}
