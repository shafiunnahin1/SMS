<?php

namespace Tests\Feature\Exams;

use App\Models\{AcademicYear, AuditLog, Batch, Enrollment, Exam, ExamGroup, ExamGroupProgram, ExamSubject, FinalResult, Institution, Program, Result, ResultSheet, Student, Subject};
use App\Services\{EnrollmentService, ExamService};
use App\Services\Exams\{AdmitCardService, FinalResultService, SeatPlanService};
use App\Services\Notifications\Announcer;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Queue};
use Tests\TestCase;

// D397 (2), D398 BRD.2: an exam of Class 10 is for this year's students or for the SSC examinees, never silently for both.
// Today is 10 March 2027: E1, E2 = the 2026 section (examinees), N1 = the 2027 section.
class ExamBatchTest extends TestCase
{
    use RefreshDatabase;

    private function open(string $slug = 'exb', string $type = 'school'): array
    {
        Queue::fake();
        $this->travelTo('2027-03-10 10:00:00');
        $i = $this->makeInstitution($slug, $type);
        $s = ['i' => $i, 'admin' => $this->makeUser($i, 'admin'), 'teacher' => $this->makeUser($i, 'teacher'), 'host' => $this->hostOf($i)];
        return $s + Tenancy::as($i, function () {
            $y = [];
            foreach ([2026, 2027] as $n) $y[$n] = AcademicYear::create(['name' => (string) $n, 'start_date' => "$n-01-01", 'end_date' => "$n-12-31", 'is_current' => $n === 2027]);
            $c10 = Program::create(['name' => 'Class 10', 'numeric_name' => 10]);
            $math = Subject::create(['program_id' => $c10->id, 'name' => 'Math', 'full_marks' => 100, 'pass_marks' => 33]);
            $b = fn ($n) => Batch::create(['program_id' => $c10->id, 'name' => 'A', 'academic_year_id' => $y[$n]->id, 'has_groups' => false]);
            [$old, $new] = [$b(2026), $b(2027)];
            $st = []; $en = [];
            foreach ([['E1', $old, '2026-01-01'], ['E2', $old, '2026-01-01'], ['N1', $new, '2027-01-01']] as $k => [$code, $batch, $at]) {
                $st[$code] = Student::create(['student_id' => $code, 'guardian_phone' => '0171111114' . $k]);
                $en[$code] = app(EnrollmentService::class)->enroll($st[$code], $batch, ['enrolled_at' => $at]);
            }
            $g = ExamGroup::create(['name' => 'Weekly', 'academic_year' => 2027]);
            ExamGroupProgram::create(['exam_group_id' => $g->id, 'program_id' => $c10->id]);
            return compact('y', 'c10', 'math', 'old', 'new', 'st', 'en', 'g');
        });
    }

    private function in(array $s, callable $fn) { return Tenancy::as(Institution::find($s['i']->id), $fn); }

    private function make(array $s, array $body = [])
    {
        return $this->api('POST', $s['host'], 'exams', $s['admin'], $body + ['name' => 'Test', 'program_id' => $s['c10']->id, 'academic_year' => 2027, 'exam_group_id' => $s['g']->id]);
    }

    /** an exam as the releases before this one left it */
    private function old(array $s, array $with = [], array $marks = []): Exam
    {
        return $this->in($s, function () use ($s, $with, $marks) {
            $e = Exam::create($with + ['name' => 'Old', 'program_id' => $s['c10']->id, 'academic_year' => 2027, 'start_date' => '2027-01-20']);
            ExamSubject::create(['exam_id' => $e->id, 'subject_id' => $s['math']->id, 'full_marks' => 100, 'pass_marks' => 33, 'exam_date' => '2027-03-20']);
            foreach ($marks as $code => $m) Result::create(['exam_id' => $e->id, 'student_id' => $s['st'][$code]->id, 'subject_id' => $s['math']->id, 'marks_obtained' => $m, 'percentage' => $m, 'is_pass' => $m >= 33]);
            return $e;
        });
    }

    private function codes($rows): array { return collect($rows)->pluck('code')->sort()->values()->all(); }

    private function sitters(array $s, int $id): array
    {
        return $this->codes($this->api('GET', $s['host'], "exams/$id/subjects/{$s['math']->id}/entry", $s['admin'])->assertOk()->json('data.rows'));
    }

    public function test_a_new_exam_is_for_this_years_students_or_the_examinees_and_the_group_remembers(): void
    {
        $s = $this->open();
        $ask = fn () => $this->api('GET', $s['host'], "exams/batch-options?program_id={$s['c10']->id}&exam_group_id={$s['g']->id}", $s['teacher'])->assertOk()->json('data');
        $this->assertSame([['id' => $s['y'][2027]->id, 'year' => '2027', 'current' => true, 'exam' => null], ['id' => $s['y'][2026]->id, 'year' => '2026', 'current' => false, 'exam' => 'ssc']], $ask()['options']);
        $this->assertSame($s['y'][2027]->id, $ask()['first']);
        $now = $this->make($s)->assertCreated()->json('data');
        $this->assertSame('2027', $now['students_year']['year']);
        $this->assertSame(['N1'], $this->sitters($s, $now['id']));
        $ssc = $this->make($s, ['academic_year_id' => $s['y'][2026]->id])->assertCreated()->json('data');
        $this->assertSame('ssc', $ssc['students_year']['exam']);
        $this->assertSame(['E1', 'E2'], $this->sitters($s, $ssc['id']));
        // the next exam of the class in the group starts with the last choice; another group with this year's
        $this->assertSame($s['y'][2026]->id, $ask()['first']);
        $this->assertSame('2026', $this->make($s)->json('data.students_year.year'));
        $this->assertSame('2027', $this->make($s, ['exam_group_id' => null])->json('data.students_year.year'));
        // an exam of one section follows its section
        $this->assertSame('2026', $this->make($s, ['batch_id' => $s['old']->id])->json('data.students_year.year'));
        $this->make($s, ['batch_id' => $s['old']->id, 'academic_year_id' => $s['y'][2027]->id])->assertStatus(422)->assertJsonPath('error', 'exam_batch_not_offered');
        $this->api('PUT', $s['host'], "exams/{$now['id']}", $s['admin'], ['academic_year_id' => $s['y'][2026]->id])->assertStatus(422);
    }

    public function test_cards_seats_dues_merit_and_messages_take_only_that_batch(): void
    {
        $s = $this->open();
        $e = $this->old($s, ['academic_year_id' => $s['y'][2026]->id], ['E1' => 80, 'E2' => 90, 'N1' => 99]);
        $this->in($s, function () use ($s, $e) {
            $this->assertSame(['E1', 'E2'], $this->codes(app(AdmitCardService::class)->build($e)['cards']));
            $this->assertSame([], app(AdmitCardService::class)->build($e, null, $s['st']['N1']->id)['cards']);
            $this->assertSame([$s['st']['E1']->id, $s['st']['E2']->id], app(SeatPlanService::class)->students($e)->pluck('student_id')->sort()->values()->all());
            $this->assertEqualsCanonicalizing([$s['st']['E1']->id, $s['st']['E2']->id], app(Announcer::class)->examStudents($e)->pluck('id')->all());
            $rows = app(ExamService::class)->meritList($e)['rows'];
            $this->assertSame([['E2', 1], ['E1', 2]], array_map(fn ($r) => [$r['code'], $r['rank']], $rows));
        });
    }

    public function test_the_list_keeps_its_students_after_they_are_promoted_or_archived(): void
    {
        $s = $this->open();
        $e = $this->old($s, ['academic_year_id' => $s['y'][2026]->id], ['E1' => 80, 'E2' => 90]);
        $null = $this->old($s, [], ['E1' => 80, 'E2' => 90]);
        $this->in($s, function () use ($s, $e, $null) {
            $svc = app(EnrollmentService::class);
            $svc->end($s['en']['E1'], 'completed');
            $svc->end($s['en']['E2'], 'promoted');
            $svc->enroll($s['st']['E2'], $s['new'], ['enrolled_at' => '2027-03-10', 'roll_no' => 44]);   // the same class again
            $rows = app(ExamService::class)->meritList($e)['rows'];
            $this->assertSame(['E1', 'E2'], $this->codes($rows));
            $this->assertNotContains(44, array_column($rows, 'roll_no'));
            $this->assertSame(['E2', 'N1'], $this->codes(app(ExamService::class)->meritList($null)['rows']));   // without a batch: as before
            $this->assertSame(2, Result::where('exam_id', $e->id)->count());
        });
    }

    public function test_the_final_result_takes_the_batch_of_its_exams(): void
    {
        $s = $this->open();
        $this->in($s, function () use ($s) {
            $mk = fn ($y, $m) => $this->old($s, ['academic_year_id' => $s['y'][$y]->id, 'exam_group_id' => $s['g']->id, 'name' => "X$y"], $m);
            $mk(2027, ['N1' => 50]); $ssc = $mk(2026, ['E1' => 80, 'E2' => 90]);
            $rule = ['components' => [['exam_group_id' => $s['g']->id, 'weight' => 100]], 'pass_percent' => 33, 'pass_rule' => 'every_subject', 'absent_policy' => 'zero', 'missing_subject_policy' => 'error'];
            $sheet = fn ($y) => ResultSheet::create(['program_id' => $s['c10']->id, 'academic_year_id' => $s['y'][$y]->id, 'name' => "Final $y", 'rule' => $rule, 'status' => 'draft']);
            $this->assertSame($ssc->id, FinalResultService::groupExam($s['g']->id, $s['c10']->id, null, $s['y'][2026]->id));
            foreach ([2026 => ['E1', 'E2'], 2027 => ['N1']] as $y => $who) {
                $out = app(FinalResultService::class)->compute($r = $sheet($y));
                $this->assertSame([], $out['missing']);
                $this->assertSame($who, FinalResult::where('result_sheet_id', $r->id)->with('student')->get()->pluck('student.student_id')->sort()->values()->all());
            }
        });
    }

    public function test_the_admin_sees_the_unset_exams_and_sets_them_without_losing_a_mark(): void
    {
        $s = $this->open();
        $none = $this->old($s, ['exam_group_id' => $s['g']->id, 'name' => 'None']);
        $both = $this->old($s, ['exam_group_id' => $s['g']->id, 'name' => 'Both'], ['E1' => 10, 'N1' => 20]);
        $sec = $this->old($s, ['batch_id' => $s['old']->id, 'academic_year_id' => $s['y'][2026]->id, 'exam_group_id' => $s['g']->id, 'name' => 'Section']);
        $list = fn ($q = '') => collect($this->api('GET', $s['host'], "exams/batches$q", $s['admin'])->assertOk()->json('data'))->keyBy('name');
        $this->assertSame(['Both', 'None'], $list()->keys()->sort()->values()->all());
        $this->assertSame(2, $list()['Both']['marks']);
        $this->assertSame(['2027', '2026'], array_column($list()['None']['options'], 'year'));
        $this->assertCount(3, $list("?exam_group_id={$s['g']->id}"));
        $this->assertSame(['2026'], array_column($list("?exam_id={$sec->id}")['Section']['options'], 'year'));
        $put = fn ($ids, $y, $u = 'admin') => $this->api('PUT', $s['host'], 'exams/batches', $s[$u], ['exam_ids' => $ids, 'academic_year_id' => $s['y'][$y]->id]);
        // all or none: the exam with marks of both batches stops the whole save
        $no = $put([$none->id, $both->id], 2026)->assertStatus(422)->assertJsonPath('error', 'exam_batch_marks_outside');
        $this->assertStringContainsString('Both', $no->json('message'));
        $this->assertMatchesRegularExpression('/(?<!:)\b1\b/', $no->json('message'));
        $this->assertStringNotContainsString(':', $no->json('message'));
        $this->assertNull($this->in($s, fn () => $none->fresh()->academic_year_id));
        $put([$none->id], 2026)->assertOk();
        $this->assertSame($s['y'][2026]->id, $this->in($s, fn () => $none->fresh()->academic_year_id));
        $this->assertSame(1, $this->in($s, fn () => AuditLog::where('action', 'exam.batch_set')->count()));
        $put([$sec->id], 2027)->assertStatus(422)->assertJsonPath('error', 'exam_batch_not_offered');
        $put([$none->id], 2027, 'teacher')->assertStatus(403);
        $this->api('GET', $s['host'], 'exams/batches', $s['teacher'])->assertStatus(403);
        // another institution's exam or year is not found
        $o = $this->open('exo'); $theirs = $this->old($o);
        $put([$none->id, $theirs->id], 2026)->assertStatus(404);
        $this->api('PUT', $s['host'], 'exams/batches', $s['admin'], ['exam_ids' => [$none->id], 'academic_year_id' => $o['y'][2026]->id])->assertStatus(404);
    }

    public function test_the_exams_of_before_get_a_batch_only_where_it_is_certain(): void
    {
        $s = $this->open();
        $c = $this->open('exc', 'coaching');
        $x = [
            'section' => [$this->old($s, ['batch_id' => $s['old']->id]), 2026],
            'examinees' => [$this->old($s, [], ['E1' => 50, 'E2' => 60]), 2026],          // January 2027, all marks of the 2026 batch
            'this year' => [$this->old($s, [], ['N1' => 50]), 2027],
            'both' => [$this->old($s, [], ['E1' => 50, 'N1' => 60]), null],
            'no marks, this year' => [$this->old($s), null],
            'no marks, last year' => [$this->old($s, ['start_date' => '2026-06-01', 'end_date' => '2026-06-10']), 2026],
            'no marks, no date' => [$this->old($s, ['start_date' => null]), null],
            'before the student came' => [$this->old($s, ['start_date' => '2026-11-01'], ['N1' => 50]), null],
            'coaching' => [$this->old($c, ['batch_id' => $c['old']->id]), null],
        ];
        // a repeater: in the 2026 section until 5 January, then in the 2027 one
        $this->in($s, function () use ($s) {
            app(EnrollmentService::class)->end($s['en']['E2'], 'promoted');
            Enrollment::whereKey($s['en']['E2']->id)->update(['left_at' => '2027-01-25']);
            app(EnrollmentService::class)->enroll($s['st']['E2'], $s['new'], ['enrolled_at' => '2027-01-26']);
        });
        DB::table('exams')->update(['academic_year_id' => null]);
        (require database_path('migrations/2027_03_07_000001_add_the_batch_of_an_exam.php'))->fill();
        foreach ($x as $why => [$e, $year]) {
            $id = DB::table('exams')->where('id', $e->id)->value('academic_year_id');
            $this->assertSame($year, $id ? (int) DB::table('academic_years')->where('id', $id)->value('name') : null, $why);
        }
    }

    public function test_a_coaching_centre_is_not_asked(): void
    {
        $s = $this->open('exq', 'coaching');
        $this->assertSame(['options' => [], 'first' => null], $this->api('GET', $s['host'], "exams/batch-options?program_id={$s['c10']->id}", $s['admin'])->assertOk()->json('data'));
        $e = $this->make($s)->assertCreated()->json('data');
        $this->assertNull($e['students_year']);
        $this->assertSame(['E1', 'E2', 'N1'], $this->sitters($s, $e['id']));
        $this->assertSame([], $this->api('GET', $s['host'], 'exams/batches', $s['admin'])->assertOk()->json('data'));
    }
}
