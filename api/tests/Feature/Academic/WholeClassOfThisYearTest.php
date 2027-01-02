<?php

namespace Tests\Feature\Academic;

use App\Models\{AcademicYear, Batch, BatchTeacher, Homework, Institution, Notice, OnlineClass, Program, Routine, Student, Subject, SyllabusUnit, Teacher, User};
use App\Services\{EnrollmentService, PeriodAttendanceService};
use App\Services\Notices\NoticeAudience;
use App\Services\OnlineClass\OnlineClassService;
use App\Services\Sms\SmsAudience;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D397 (3) BRD.3: the whole class means this year's students. Today is Wednesday 10 March 2027: E1 = the 2026 section of Class 10 (an SSC
// examinee), N1 = the 2027 section. Each has a login and a parent.
class WholeClassOfThisYearTest extends TestCase
{
    use RefreshDatabase;

    private function open(string $slug = 'wct', string $type = 'school'): array
    {
        Queue::fake();
        $this->travelTo('2027-03-10 10:00:00');
        $i = $this->makeInstitution($slug, $type);
        $u = fn ($name, $role) => User::create(['institution_id' => $i->id, 'name' => $name, 'email' => "$name-$slug@example.test", 'password' => 'Secret@1234', 'role' => $role, 'is_active' => true]);
        $s = ['i' => $i, 'admin' => $this->makeUser($i, 'admin'), 'host' => $this->hostOf($i), 'E1' => $u('e1', 'student'), 'N1' => $u('n1', 'student'),
            'pE1' => $u('pe1', 'parent'), 'pN1' => $u('pn1', 'parent'), 'tu' => $u('tu', 'teacher'), 'tu2' => $u('tu2', 'teacher')];
        return $s + Tenancy::as($i, function () use ($s) {
            $y = [];
            foreach ([2026, 2027] as $n) $y[$n] = AcademicYear::create(['name' => (string) $n, 'start_date' => "$n-01-01", 'end_date' => "$n-12-31", 'is_current' => $n === 2027]);
            $c10 = Program::create(['name' => 'Class 10', 'numeric_name' => 10]);
            $t = Teacher::create(['user_id' => $s['tu']->id, 'employee_id' => 'T1']);
            $t2 = Teacher::create(['user_id' => $s['tu2']->id, 'employee_id' => 'T2']);
            $math = Subject::create(['program_id' => $c10->id, 'name' => 'Math', 'full_marks' => 100, 'pass_marks' => 33, 'teacher_id' => $t->id]);
            $b = fn ($n) => Batch::create(['program_id' => $c10->id, 'name' => "S$n", 'academic_year_id' => $y[$n]->id]);
            [$old, $new] = [$b(2026), $b(2027)];
            $st = [];
            foreach ([['E1', $old, '2026-01-01'], ['N1', $new, '2027-01-01']] as $k => [$code, $batch, $at]) {
                $st[$code] = Student::create(['student_id' => $code, 'user_id' => $s[$code]->id, 'guardian_phone' => '0171111115' . $k]);
                $st[$code]->parents()->attach($s["p$code"]->id, ['institution_id' => $s['i']->id, 'is_primary' => true]);
                app(EnrollmentService::class)->enroll($st[$code], $batch, ['enrolled_at' => $at]);
            }
            return compact('y', 'c10', 'math', 'old', 'new', 'st', 't', 't2');
        });
    }

    private function in(array $s, callable $fn) { return Tenancy::as(Institution::find($s['i']->id), $fn); }

    private function get_(array $s, string $who, string $path): array { return $this->api('GET', $s['host'], $path, $s[$who])->assertOk()->json('data'); }

    private function slot(array $s, array $with = []) { return $this->api('POST', $s['host'], 'routines', $s['admin'], $with + ['program_id' => $s['c10']->id, 'subject_id' => $s['math']->id, 'teacher_id' => $s['t']->id, 'day_of_week' => 'wed', 'start_time' => '10:00', 'end_time' => '10:40']); }

    public function test_the_routine_of_the_class_and_of_the_examinees_stand_side_by_side(): void
    {
        $s = $this->open();
        $class = $this->slot($s)->assertCreated()->json('data.id');
        // another teacher: the examinees' section has its own period at that time, this year's section has not
        $this->slot($s, ['teacher_id' => $s['t2']->id, 'batch_id' => $s['new']->id])->assertStatus(422)->assertJsonPath('error', 'routine_conflict');
        $own = $this->slot($s, ['teacher_id' => $s['t2']->id, 'batch_id' => $s['old']->id])->assertCreated()->json('data.id');
        $this->slot($s, ['teacher_id' => $s['t2']->id, 'batch_id' => $s['old']->id, 'start_time' => '10:20', 'end_time' => '11:00'])->assertStatus(422);
        // never the same teacher or room twice
        $this->slot($s, ['batch_id' => $s['old']->id, 'start_time' => '10:30', 'end_time' => '11:10'])->assertStatus(422);
        $this->slot($s, ['room_no' => '5', 'start_time' => '12:00', 'end_time' => '12:40'])->assertCreated();
        $this->slot($s, ['room_no' => '5', 'start_time' => '12:00', 'end_time' => '12:40', 'teacher_id' => $s['t2']->id, 'batch_id' => $s['old']->id])->assertStatus(422);
        $ids = fn ($rows) => array_column($rows, 'id');
        $this->assertSame([$own], $ids($this->get_($s, 'E1', 'routines')));
        $this->assertContains($class, $ids($this->get_($s, 'N1', 'routines')));
        $this->assertNotContains($own, $ids($this->get_($s, 'N1', 'routines')));
        $this->assertSame([$own], $ids($this->get_($s, 'admin', "routines?program_id={$s['c10']->id}&batch_id={$s['old']->id}")));
        $this->api('GET', $s['host'], "routines/{$s['c10']->id}/print", $s['admin'])->assertOk();
        // period attendance: the class list of the whole-class period is this year's; a day of last year keeps the list of then
        $list = fn ($id, $day) => $this->in($s, fn () => array_column(app(PeriodAttendanceService::class)->roster(Routine::find($id), $day), 'student_id'));
        $this->assertSame([$s['st']['N1']->id], $list($class, '2027-03-10'));
        $this->assertSame([$s['st']['E1']->id], $list($own, '2027-03-10'));
        $this->assertEqualsCanonicalizing([$s['st']['E1']->id, $s['st']['N1']->id], $list($class, '2026-11-04'));
        $this->api('POST', $s['host'], 'period-attendance', $s['tu'], ['routine_id' => $class, 'date' => '2027-03-10', 'records' => [['student_id' => $s['st']['E1']->id, 'status' => 'present']]])->assertStatus(422);
    }

    public function test_a_notice_for_the_class_is_this_years_and_one_choice_reaches_all_examinees(): void
    {
        $s = $this->open();
        $this->in($s, fn () => BatchTeacher::create(['batch_id' => $s['old']->id, 'teacher_id' => $s['t2']->id, 'subject_id' => $s['math']->id]));
        $send = fn (array $b) => $this->api('POST', $s['host'], 'notices', $s['admin'], $b + ['title' => 'N', 'content' => 'Text', 'target' => 'all']);
        $class = $send(['program_id' => $s['c10']->id])->assertCreated()->json('data.id');
        $all = $send([])->assertCreated()->json('data.id');
        $ex = $send(['examinees' => 'all'])->assertCreated()->assertJsonPath('data.batch_id', $s['old']->id)->json('data.id');
        $was = $this->in($s, fn () => Notice::create(['title' => 'Last year', 'content' => 'x', 'target' => 'all', 'program_id' => $s['c10']->id, 'published_at' => '2026-06-01 10:00:00'])->id);
        $sees = fn ($who) => array_column($this->get_($s, $who, 'notices'), 'id');
        foreach (['E1', 'pE1', 'tu2'] as $who) $this->assertEqualsCanonicalizing([$all, $ex, $was], $sees($who), $who);
        foreach (['N1', 'pN1'] as $who) $this->assertEqualsCanonicalizing([$class, $all, $was], $sees($who), $who);
        $to = fn ($id) => $this->in($s, fn () => app(NoticeAudience::class)->recipients(Notice::find($id)));
        $this->assertEqualsCanonicalizing([$s['N1']->id, $s['pN1']->id], $to($class));
        $this->assertEqualsCanonicalizing([$s['E1']->id, $s['pE1']->id, $s['tu2']->id], $to($ex));
        $this->assertContains($s['E1']->id, $to($all));
        // a second class with examinees: one notice each, and the public site gets it once
        $this->in($s, function () use ($s) {
            $b = Batch::create(['program_id' => Program::create(['name' => 'Class 12', 'numeric_name' => 12])->id, 'name' => 'H', 'academic_year_id' => $s['y'][2026]->id]);
            app(EnrollmentService::class)->enroll(Student::create(['student_id' => 'E3', 'guardian_phone' => '01711111159']), $b, ['enrolled_at' => '2026-01-01']);
        });
        $ids = fn ($exam) => $send(['examinees' => $exam])->assertCreated()->json('data.batch_id');
        $last = fn () => $this->in($s, fn () => Notice::max('id'));
        $n = $last();
        $this->assertSame($s['old']->id, $ids('ssc'));
        $this->assertNotSame($s['old']->id, $ids('hsc'));
        $this->assertSame($n + 2, $last());      // one each: SSC and HSC are not mixed
        $before = $last();
        $send(['examinees' => 'all', 'is_public' => true])->assertCreated();
        $this->assertSame([true, false], $this->in($s, fn () => Notice::where('id', '>', $before)->orderBy('id')->get()->map(fn ($n) => $n->is_public)->all()));
        $this->api('PUT', $s['host'], "notices/$ex", $s['admin'], ['examinees' => 'all'])->assertStatus(422);
    }

    public function test_an_sms_to_the_class_is_this_years_and_one_choice_reaches_all_examinees(): void
    {
        $s = $this->open();
        $to = fn (array $a) => $this->in($s, fn () => array_map('strval', array_keys(app(SmsAudience::class)->build($a, 'x', Tenancy::current(), 'bn')['to'])));
        $this->assertSame(['01711111151'], $to(['type' => 'program', 'ids' => [$s['c10']->id]]));
        $this->assertSame(['01711111150'], $to(['type' => 'batch', 'ids' => [$s['old']->id]]));
        $this->assertSame(['01711111150'], $to(['type' => 'examinees']));
        $this->assertEqualsCanonicalizing(['01711111150', '01711111151'], $to(['type' => 'all_parents']));
        $this->in($s, function () use ($s) {
            $this->assertSame([$s['pE1']->id], app(SmsAudience::class)->accounts(['type' => 'examinees']));
            $this->assertSame(['examinees_ssc'], array_values(array_filter(SmsAudience::offered(), fn ($t) => str_starts_with($t, 'examinees'))));
            $b = Batch::create(['program_id' => Program::create(['name' => 'Class 12', 'numeric_name' => 12])->id, 'name' => 'H', 'academic_year_id' => $s['y'][2026]->id]);
            app(EnrollmentService::class)->enroll(Student::create(['student_id' => 'E3', 'guardian_phone' => '01711111159']), $b, ['enrolled_at' => '2026-01-01']);
            $this->assertSame(['examinees_ssc', 'examinees_hsc', 'examinees'], array_values(array_filter(SmsAudience::offered(), fn ($t) => str_starts_with($t, 'examinees'))));
        });
        $this->assertSame(['01711111150'], $to(['type' => 'examinees_ssc']));
        $this->assertSame(['01711111159'], $to(['type' => 'examinees_hsc']));
        $this->assertEqualsCanonicalizing(['01711111150', '01711111159'], $to(['type' => 'examinees']));
        $this->in($this->open('wcc', 'coaching'), fn () => $this->assertNotContains('examinees', SmsAudience::offered()));
    }

    public function test_homework_online_classes_and_the_syllabus_of_the_class_are_this_years(): void
    {
        $s = $this->open();
        $hw = fn ($batch, $title, $at = null) => $this->in($s, function () use ($s, $batch, $title, $at) {
            $h = Homework::create(['teacher_id' => $s['t']->id, 'program_id' => $s['c10']->id, 'batch_id' => $batch, 'subject_id' => $s['math']->id, 'title' => $title]);
            if ($at) Homework::whereKey($h->id)->update(['created_at' => $at]);
            return $h->id;
        });
        [$class, $own, $was] = [$hw(null, 'class'), $hw($s['old']->id, 'own'), $hw(null, 'last year', '2026-05-01 10:00:00')];
        $titles = fn ($who) => array_column($this->get_($s, $who, 'student/homework'), 'title');
        $this->assertEqualsCanonicalizing(['own', 'last year'], $titles('E1'));
        $this->assertEqualsCanonicalizing(['class', 'last year'], $titles('N1'));
        $this->api('GET', $s['host'], "homework/$class", $s['E1'])->assertNotFound();
        $this->api('GET', $s['host'], "homework/$was", $s['E1'])->assertOk();
        $this->in($s, fn () => $this->assertSame([$s['st']['N1']->id], Homework::find($class)->audience()->pluck('id')->all()));

        $oc = fn ($batch) => $this->in($s, fn () => OnlineClass::create(['teacher_id' => $s['t']->id, 'program_id' => $s['c10']->id, 'batch_id' => $batch, 'subject_id' => $s['math']->id, 'title' => 'L', 'platform' => 'zoom', 'meeting_link' => 'https://example.com/m', 'scheduled_at' => '2027-03-11 10:00:00', 'duration_minutes' => 40, 'status' => 'scheduled'])->id);
        [$c1, $c2] = [$oc(null), $oc($s['old']->id)];
        $this->in($s, function () use ($s, $c1, $c2) {
            $o = app(OnlineClassService::class);
            $this->assertSame([$s['st']['N1']->id], $o->students(OnlineClass::find($c1))->modelKeys());
            $this->assertSame([$c2], $o->forStudent($s['st']['E1'])->pluck('id')->all());
            $this->assertSame([$c1], $o->forStudent($s['st']['N1'])->pluck('id')->all());
            SyllabusUnit::create(['program_id' => $s['c10']->id, 'subject_id' => $s['math']->id, 'title' => 'Sets', 'sort_order' => 1]);
        });
        $this->assertSame([$s['new']->id], array_column(array_column($this->get_($s, 'admin', "syllabus/overview?program_id={$s['c10']->id}"), 'batch'), 'id'));
        $this->assertSame(1, $this->get_($s, 'admin', "syllabus/coverage?batch_id={$s['old']->id}&subject_id={$s['math']->id}")['leaves']);
    }

    public function test_a_coaching_centre_keeps_its_whole_course(): void
    {
        $s = $this->open('wcq', 'coaching');
        $this->slot($s)->assertCreated();
        $this->slot($s, ['teacher_id' => $s['t2']->id, 'batch_id' => $s['old']->id])->assertStatus(422);
        $id = $this->api('POST', $s['host'], 'notices', $s['admin'], ['title' => 'N', 'content' => 'T', 'target' => 'students', 'program_id' => $s['c10']->id])->assertCreated()->json('data.id');
        $this->in($s, fn () => $this->assertEqualsCanonicalizing([$s['E1']->id, $s['N1']->id], app(NoticeAudience::class)->recipients(Notice::find($id))));
        $this->api('POST', $s['host'], 'notices', $s['admin'], ['title' => 'N', 'content' => 'T', 'target' => 'all', 'examinees' => 'all'])->assertStatus(422)->assertJsonPath('error', 'no_examinees');
    }
}
