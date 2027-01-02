<?php

namespace Tests\Feature\Fees;

use App\Models\{AcademicYear, AuditLog, Batch, Enrollment, FeeCategory, FeePayment, FeeStructure, Institution, Program, Student, StudentTransport, TransportRoute, YearStudent};
use App\Services\{EnrollmentService, FeeService};
use App\Support\{Examinees, Tenancy};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Queue};
use Tests\TestCase;

// D397 BRD.1: the SSC / HSC examinees owe their own academic year until paid or waived and no tuition after it; each other regular fee
// only while switched on; the class 9 / 11 dues only after the admin saw them. Today is 10 March 2027 unless a test says otherwise.
class ExamineeFeesTest extends TestCase
{
    use RefreshDatabase;

    private function open(string $slug = 'brd', string $type = 'school'): array
    {
        Queue::fake();
        $this->travelTo('2027-03-10 10:00:00');
        $i = $this->makeInstitution($slug, $type);
        $s = ['i' => $i, 'admin' => $this->makeUser($i, 'admin'), 'host' => $this->hostOf($i)];
        return $s + Tenancy::as($i, function () {
            $y = [];
            foreach ([2025, 2026, 2027] as $n) $y[$n] = AcademicYear::create(['name' => (string) $n, 'start_date' => "$n-01-01", 'end_date' => "$n-12-31", 'is_current' => $n === 2027]);
            $tuition = FeeCategory::create(['name' => 'Tuition', 'amount' => '500.00', 'frequency' => 'monthly']);
            $c9 = Program::create(['name' => 'Class 9', 'numeric_name' => 9]); $c10 = Program::create(['name' => 'Class 10', 'numeric_name' => 10]);
            $b = fn ($p, $n) => Batch::create(['program_id' => $p->id, 'name' => 'A', 'academic_year_id' => $y[$n]->id, 'has_groups' => false]);
            [$b9, $old, $new] = [$b($c9, 2025), $b($c10, 2026), $b($c10, 2027)];
            $st = Student::create(['student_id' => 'S-1', 'guardian_phone' => '01711111131']);
            $svc = app(EnrollmentService::class);
            $nine = $svc->enroll($st, $b9, ['enrolled_at' => '2025-01-01']);
            $svc->end($nine, 'promoted'); $nine->update(['left_at' => '2026-01-02']);
            $ten = $svc->enroll($st, $old, ['enrolled_at' => '2026-01-01']);
            $junior = Student::create(['student_id' => 'S-2', 'guardian_phone' => '01711111132']);
            $svc->enroll($junior, $new, ['enrolled_at' => '2027-01-01']);
            return compact('y', 'tuition', 'c9', 'c10', 'old', 'new', 'st', 'nine', 'ten', 'junior');
        });
    }

    private function in(array $s, callable $fn) { return Tenancy::as(Institution::find($s['i']->id), $fn); }

    /** [head => periods] of the unpaid dues */
    private function dues(array $s, ?Student $st = null): array
    {
        return $this->in($s, fn () => app(FeeService::class)->dueLines(($st ?? $s['st'])->fresh())->groupBy('category')->map(fn ($g) => $g->pluck('period')->all())->all());
    }

    private function months(int $y, int $from = 1, int $to = 12): array { return array_map(fn ($m) => sprintf('%d-%02d', $y, $m), range($from, $to)); }

    public function test_tuition_stops_with_the_academic_year_and_the_unpaid_months_stay(): void
    {
        $s = $this->open();
        $this->assertSame(['Tuition' => $this->months(2026)], $this->dues($s));
        $this->assertSame(['Tuition' => $this->months(2027, 1, 3)], $this->dues($s, $s['junior']));
        // paying one month settles that month only; money and receipts are not touched by any of this
        $this->api('POST', $s['host'], 'fees/collect', $s['admin'], ['student_id' => $s['st']->id, 'payment_method' => 'cash',
            'lines' => [['key' => "{$s['ten']->id}:{$s['tuition']->id}:2026-01", 'paid_amount' => '500.00']]])->assertSuccessful();
        $this->assertSame(['Tuition' => $this->months(2026, 2)], $this->dues($s));
        // a year later the same months are still there: no 12-month limit
        $this->travelTo('2028-02-10 10:00:00');
        $this->assertSame(['Tuition' => $this->months(2026, 2)], $this->dues($s));
        $this->assertSame(1, $this->in($s, fn () => FeePayment::count()));
    }

    public function test_who_is_an_examinee(): void
    {
        $s = $this->open();
        $year = fn () => $this->in($s, fn () => Examinees::year(Enrollment::find($s['ten']->id))?->name);
        $this->assertSame('2026', $year());
        // a place in the next year (the same class again) = not an examinee; a cancelled place does not count
        $place = $this->in($s, fn () => YearStudent::create(['academic_year_id' => $s['y'][2027]->id, 'program_id' => $s['c10']->id, 'student_id' => $s['st']->id, 'source' => 'repeat', 'admitted_at' => '2026-12-20']));
        $this->assertNull($year());
        $this->in($s, fn () => $place->update(['status' => 'cancelled']));
        $this->assertSame('2026', $year());
        // the class has to be a final stage and the year has to be over
        $this->in($s, fn () => $s['c10']->update(['board_stage' => null]));
        $this->assertNull($year());
        $this->in($s, fn () => $s['c10']->update(['board_stage' => 'ssc_final']));
        $this->travelTo('2026-12-31 10:00:00');
        $this->assertSame('2026', $year());      // switched to 2027 before the last day
        $this->in($s, function () use ($s) { $s['y'][2027]->update(['is_current' => false]); $s['y'][2026]->update(['is_current' => true]); });
        $this->assertNull($year());
        // a coaching centre has no examinees
        $this->travelTo('2027-03-10 10:00:00');
        $c = $this->open('brd-coach', 'coaching');
        $this->assertNull($this->in($c, fn () => Examinees::year(Enrollment::find($c['ten']->id))));
        $this->assertContains('2027-03', $this->dues($c)['Tuition']);
    }

    public function test_a_school_that_has_not_started_the_new_year_keeps_its_dues(): void
    {
        $s = $this->open();
        $late = $this->in($s, function () use ($s) {
            $s['y'][2027]->update(['is_current' => false]); $s['y'][2026]->update(['is_current' => true]);
            $st = Student::create(['student_id' => 'S-3', 'guardian_phone' => '01711111133']);
            app(EnrollmentService::class)->enroll($st, $s['old'], ['enrolled_at' => '2027-02-09']);
            return $st;
        });
        $who = fn () => $this->in($s, fn () => Examinees::all()->pluck('student_id')->all());
        // 2026 is still the current year: whoever was enrolled after its last day is an ordinary student and pays on
        $this->assertSame(['Tuition' => $this->months(2027, 2, 3)], $this->dues($s, $late));
        $this->assertSame([$s['st']->id], $who());
        $this->assertSame(['Tuition' => $this->months(2026)], $this->dues($s));
        // 2027 has started: everybody left in the section of 2026 is an examinee, also one entered late
        $this->in($s, function () use ($s) { $s['y'][2026]->update(['is_current' => false]); $s['y'][2027]->update(['is_current' => true]); });
        $this->assertSame([$s['st']->id, $late->id], $who());
        $this->assertSame([], $this->dues($s, $late));
    }

    public function test_other_fees_only_while_switched_on(): void
    {
        $s = $this->open();
        [$lab, $session] = $this->in($s, function () use ($s) {
            $route = TransportRoute::create(['name' => 'R1', 'monthly_fee' => '300.00']);
            app(\App\Services\Transport\TransportService::class)->feeCategory();
            StudentTransport::create(['student_id' => $s['st']->id, 'route_id' => $route->id, 'started_on' => '2026-11-01']);
            return [FeeCategory::create(['name' => 'Lab', 'amount' => '50.00', 'frequency' => 'monthly']), FeeCategory::create(['name' => 'Session', 'amount' => '900.00', 'frequency' => 'yearly'])];
        });
        $bus = $this->in($s, fn () => FeeCategory::where('name', \App\Services\Transport\TransportService::FEE_CATEGORY)->first());
        $base = ['Tuition' => $this->months(2026), 'Lab' => $this->months(2026), 'Session' => ['2026'], $bus->name => ['2026-11', '2026-12']];
        $this->assertSame($base, $this->dues($s));

        $put = fn ($c, bool $on) => $this->api('PUT', $s['host'], "fees/examinees/heads/{$c->id}", $s['admin'], ['on' => $on]);
        $view = $this->api('GET', $s['host'], 'fees/examinees', $s['admin'])->assertOk()->assertJsonPath('data.students', 1)->json('data.heads');
        $this->assertEqualsCanonicalizing(['Lab', 'Session', $bus->name], array_column($view, 'name'));
        $this->assertSame([false], array_values(array_unique(array_column($view, 'on'))));
        foreach ([$lab, $session, $bus] as $c) $put($c, true)->assertOk();
        $put($s['tuition'], true)->assertStatus(422);      // never the monthly tuition
        // from this month, never from January
        $this->assertSame(['Tuition' => $this->months(2026), 'Lab' => [...$this->months(2026), '2027-03'], 'Session' => ['2026', '2027'], $bus->name => ['2026-11', '2026-12', '2027-03']], $this->dues($s));

        $set = fn (bool $on) => $this->in($s, fn () => app(\App\Services\Fees\ExamineeFees::class)->setHead($lab, $on));      // the trial of the demo school is over by then
        $this->travelTo('2027-05-04 10:00:00');
        $set(false);
        $this->travelTo('2027-08-01 10:00:00');
        $this->assertSame([...$this->months(2026), '2027-03', '2027-04', '2027-05'], $this->dues($s)['Lab']);      // the months it was on stay
        $set(true); $set(false);                                                      // a slip of the same day leaves nothing
        $this->assertNotContains('2027-08', $this->dues($s)['Lab']);
        $this->assertSame(6, $this->in($s, fn () => AuditLog::where('action', 'examinee_fees.head')->count()));
        // this year's class 10 pays as before
        $this->assertSame($this->months(2027, 1, 8), $this->dues($s, $s['junior'])['Lab']);
    }

    public function test_a_fee_set_for_their_own_section_is_taken(): void
    {
        $s = $this->open();
        $this->in($s, function () use ($s) {
            $form = FeeCategory::create(['name' => 'Form', 'amount' => '0', 'frequency' => 'once', 'applicable_to' => 'program_specific']);
            FeeStructure::create(['program_id' => $s['c10']->id, 'batch_id' => $s['old']->id, 'fee_category_id' => $form->id, 'amount' => '2200.00', 'academic_year_id' => 0]);
        });
        $this->assertSame(['once'], $this->dues($s)['Form']);
        $this->assertArrayNotHasKey('Form', $this->dues($s, $s['junior']));
    }

    public function test_class_nine_dues_only_after_the_admin_saw_them(): void
    {
        $s = $this->open();
        $this->assertSame(['Tuition' => $this->months(2026)], $this->dues($s));
        $get = fn () => $this->api('GET', $s['host'], 'fees/examinees/first-stage', $s['admin'])->assertOk();
        $put = fn (array $d) => $this->api('PUT', $s['host'], 'fees/examinees/first-stage', $s['admin'], $d);
        $get()->assertJsonPath('data.on', false)->assertJsonPath('data.students', 1)->assertJsonPath('data.total', '6000.00')->assertJsonPath('data.rows.0.student_id', 'S-1')->assertJsonPath('data.rows.0.items.0.count', 12);
        $put(['on' => true])->assertStatus(422);
        $put(['on' => true, 'students' => 1, 'total' => '5500.00'])->assertStatus(409)->assertJsonPath('error', 'examinee_dues_changed');
        $this->assertSame(['Tuition' => $this->months(2026)], $this->dues($s));
        $put(['on' => true, 'students' => 1, 'total' => '6000.00'])->assertOk()->assertJsonPath('data.first_stage', true);
        $this->assertSame(['Tuition' => [...$this->months(2025), ...$this->months(2026)]], $this->dues($s));
        // it can be paid, on the class 9 enrollment
        $this->api('POST', $s['host'], 'fees/collect', $s['admin'], ['student_id' => $s['st']->id, 'payment_method' => 'cash',
            'lines' => [['key' => "{$s['nine']->id}:{$s['tuition']->id}:2025-01", 'paid_amount' => '500.00']]])->assertSuccessful();
        $get()->assertJsonPath('data.total', '5500.00');
        $put(['on' => false])->assertOk();
        $this->assertSame(['Tuition' => $this->months(2026)], $this->dues($s));
        $log = $this->in($s, fn () => AuditLog::where('action', 'examinee_fees.first_stage')->get());
        $this->assertCount(2, $log);
        $this->assertStringNotContainsString('6000', $log->toJson());      // no amount in the log (G9)
    }

    public function test_only_the_admin_of_this_institution(): void
    {
        $s = $this->open();
        $o = $this->open('brd-other');
        foreach (['teacher', 'accountant', 'parent'] as $role) {
            $u = $this->makeUser($s['i'], $role);
            $this->api('GET', $s['host'], 'fees/examinees', $u)->assertForbidden();
            $this->api('PUT', $s['host'], 'fees/examinees/first-stage', $u, ['on' => false])->assertForbidden();
        }
        $this->api('PUT', $s['host'], "fees/examinees/heads/{$o['tuition']->id}", $s['admin'], ['on' => true])->assertNotFound();
        $this->api('PUT', $s['host'], 'fees/examinees/first-stage', $s['admin'], ['on' => true, 'students' => 1, 'total' => '6000.00'])->assertOk();
        $this->assertSame(['Tuition' => $this->months(2026)], $this->dues($o));
    }

    public function test_section_lists_mark_an_earlier_year(): void
    {
        $s = $this->open();
        $rows = collect($this->api('GET', $s['host'], 'batches?status=all', $s['admin'])->assertOk()->json('data'))->keyBy('id');
        $this->assertSame(['year' => '2026', 'exam' => 'ssc'], $rows[$s['old']->id]['mark']);
        $this->assertNull($rows[$s['new']->id]['mark']);
        $this->assertSame(['year' => '2025', 'exam' => null], $rows->firstWhere('program.id', $s['c9']->id)['mark']);
        $this->in($s, fn () => \App\Models\Subject::create(['name' => 'Math', 'code' => 'M', 'program_id' => $s['c10']->id]));      // homework lists the sections of classes with a subject
        foreach (['homework/options', 'online-classes/options', 'online-exams/options'] as $url) {
            $this->assertSame('ssc', collect($this->api('GET', $s['host'], $url, $s['admin'])->assertOk()->json('data.batches'))->firstWhere('id', $s['old']->id)['mark']['exam'], $url);
        }
    }

    public function test_the_migration_fills_only_what_is_empty(): void
    {
        $s = $this->open();
        $c = $this->open('brd-c', 'coaching');
        DB::table('programs')->whereIn('id', [$s['c9']->id, $s['c10']->id, $c['c10']->id])->update(['board_stage' => null]);
        DB::table('enrollments')->where('id', '!=', $s['ten']->id)->update(['session_label' => null]);
        DB::table('enrollments')->where('id', $s['ten']->id)->update(['session_label' => 'by hand']);
        $m = require database_path('migrations/2027_02_28_000001_fill_board_stages_and_session_labels.php');
        $m->up(); $m->up();
        $this->assertSame(['ssc_first', 'ssc_final', null], array_map(fn ($id) => DB::table('programs')->where('id', $id)->value('board_stage'), [$s['c9']->id, $s['c10']->id, $c['c10']->id]));
        $label = fn ($id) => DB::table('enrollments')->where('id', $id)->value('session_label');
        $this->assertSame(['2025-26', 'by hand', null], [$label($s['nine']->id), $label($s['ten']->id), $label($c['ten']->id)]);
        $this->assertSame('2026-27', DB::table('enrollments')->where('student_id', $s['junior']->id)->value('session_label'));
        DB::table('enrollments')->where('id', $s['ten']->id)->update(['session_label' => null]);
        $m->up();
        $this->assertSame('2025-26', $label($s['ten']->id));      // kept from class 9
        $m->down();
        $this->assertSame('2025-26', $label($s['ten']->id));
    }
}
