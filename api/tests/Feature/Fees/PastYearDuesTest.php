<?php

namespace Tests\Feature\Fees;

use App\Models\{AcademicYear, AuditLog, Batch, Enrollment, FeeCategory, FeePayment, Institution, Program, Student, StudentTransport, TransportRoute};
use App\Services\{EnrollmentService, FeeService};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D399 YR.3: the unpaid dues of the year just ended stay listed after the move to the next class, until paid or waived, once the admin saw
// them and switched that year on. Class 5 in 2026 -> class 6 in 2027; today is 10 March 2027 unless a test says otherwise.
class PastYearDuesTest extends TestCase
{
    use RefreshDatabase;

    private function open(string $slug = 'yr3', string $type = 'school', int $class = 5): array
    {
        Queue::fake();
        $this->travelTo('2027-03-10 10:00:00');
        $i = $this->makeInstitution($slug, $type);
        $s = ['i' => $i, 'admin' => $this->makeUser($i, 'admin'), 'host' => $this->hostOf($i)];
        return $s + Tenancy::as($i, function () use ($class) {
            $y = [];
            foreach ([2025, 2026, 2027] as $n) $y[$n] = AcademicYear::create(['name' => (string) $n, 'start_date' => "$n-01-01", 'end_date' => "$n-12-31", 'is_current' => $n === 2027]);
            $tuition = FeeCategory::create(['name' => 'Tuition', 'amount' => '500.00', 'frequency' => 'monthly']);
            $p = Program::create(['name' => "Class $class", 'numeric_name' => $class]); $n = Program::create(['name' => 'Class ' . ($class + 1), 'numeric_name' => $class + 1]);
            $b = fn ($p, $y) => Batch::create(['program_id' => $p->id, 'name' => 'A', 'academic_year_id' => $y->id, 'has_groups' => false]);
            [$old, $new] = [$b($p, $y[2026]), $b($n, $y[2027])];
            $st = Student::create(['student_id' => 'S-1', 'guardian_phone' => '01711111131']);
            $svc = app(EnrollmentService::class);
            $five = $svc->enroll($st, $old, ['enrolled_at' => '2026-01-01', 'roll_no' => 1]);
            $svc->end($five, 'promoted'); $five->update(['left_at' => '2027-01-02']);
            $six = $svc->enroll($st, $new, ['enrolled_at' => '2027-01-01', 'roll_no' => 1]);
            return compact('y', 'tuition', 'old', 'new', 'st', 'five', 'six');
        });
    }

    private function in(array $s, callable $fn) { return Tenancy::as(Institution::find($s['i']->id), $fn); }

    /** [head => periods] of the unpaid dues */
    private function dues(array $s): array
    {
        return $this->in($s, fn () => app(FeeService::class)->dueLines($s['st']->fresh())->groupBy('category')->map(fn ($g) => $g->pluck('period')->all())->all());
    }

    private function months(int $y, int $from = 1, int $to = 12): array { return array_map(fn ($m) => sprintf('%d-%02d', $y, $m), range($from, $to)); }

    private function see(array $s, int $y = 2026) { return $this->api('GET', $s['host'], "fees/past-years/{$s['y'][$y]->id}", $s['admin']); }

    private function save(array $s, array $d, int $y = 2026) { return $this->api('PUT', $s['host'], "fees/past-years/{$s['y'][$y]->id}", $s['admin'], $d); }

    private function switchOn(array $s, int $y = 2026): void
    {
        $d = $this->see($s, $y)->assertOk()->json('data');
        $this->save($s, ['on' => true, 'students' => $d['students'], 'total' => $d['total']], $y)->assertOk();
    }

    public function test_only_after_the_admin_saw_names_and_total(): void
    {
        $s = $this->open();
        $now = $this->months(2027, 1, 3);
        $this->assertSame(['Tuition' => $now], $this->dues($s));
        $this->api('GET', $s['host'], 'fees/past-years', $s['admin'])->assertOk()->assertExactJson(['success' => true, 'data' => ['years' => [['id' => $s['y'][2026]->id, 'name' => '2026', 'on' => false]]]]);
        $this->see($s)->assertOk()->assertJsonPath('data.students', 1)->assertJsonPath('data.total', '6000.00')->assertJsonPath('data.rows.0.student_id', 'S-1')->assertJsonPath('data.rows.0.items.0.count', 12);
        $this->save($s, ['on' => true])->assertStatus(422);
        $this->save($s, ['on' => true, 'students' => 1, 'total' => '5500.00'])->assertStatus(409)->assertJsonPath('error', 'examinee_dues_changed');
        $this->assertSame(['Tuition' => $now], $this->dues($s));
        $this->save($s, ['on' => true, 'students' => 1, 'total' => '6000.00'])->assertOk()->assertJsonPath('data.years.0.on', true);
        $this->assertSame(['Tuition' => [...$now, ...$this->months(2026)]], $this->dues($s));
        $this->save($s, ['on' => false])->assertOk()->assertJsonPath('data.years.0.on', false);
        $this->assertSame(['Tuition' => $now], $this->dues($s));
        $log = $this->in($s, fn () => AuditLog::where('action', 'past_year_dues.set')->get());
        $this->assertCount(2, $log);
        $this->assertStringNotContainsString('6000', $log->toJson());      // no amount in the log (G9)
    }

    public function test_until_paid_or_waived_and_no_payment_is_touched(): void
    {
        $s = $this->open();
        $key = fn (string $m) => "{$s['five']->id}:{$s['tuition']->id}:$m";
        $pay = fn (string $m, string $amount) => $this->api('POST', $s['host'], 'fees/collect', $s['admin'], ['student_id' => $s['st']->id, 'payment_method' => 'cash', 'lines' => [['key' => $key($m), 'paid_amount' => $amount]]]);
        $pay('2026-01', '500.00')->assertStatus(422);      // not listed, not collected
        $this->switchOn($s);
        $pay('2026-01', '500.00')->assertSuccessful();
        $pay('2026-02', '200.00')->assertSuccessful();
        $this->api('POST', $s['host'], 'fees/waivers', $s['admin'], ['student_id' => $s['st']->id, 'fee_category_id' => $s['tuition']->id, 'period' => '2026-03', 'basis' => 'percent', 'value' => '100', 'reason' => 'poor'])->assertSuccessful();
        $this->assertSame([...$this->months(2027, 1, 3), ...$this->months(2026, 4)], array_values(array_diff($this->dues($s)['Tuition'], ['2026-02'])));
        $this->see($s)->assertJsonPath('data.total', '4800.00');      // 300 + 9 x 500
        $before = $this->in($s, fn () => FeePayment::orderBy('id')->get()->toJson());
        // a year and more later: still there, and the year stays in the list of switches
        $this->travelTo('2028-02-10 10:00:00');
        $this->assertContains('2026-02', $this->dues($s)['Tuition']);
        $this->in($s, fn () => app(\App\Services\Fees\PastYearDues::class)->set($s['y'][2026], false, null, null));
        $this->assertNotContains('2026-02', $this->dues($s)['Tuition']);
        $this->assertSame(['2027' => false, '2026' => false], $this->in($s, fn () => collect(app(\App\Services\Fees\PastYearDues::class)->view()['years'])->pluck('on', 'name')->all()));
        $this->assertSame($before, $this->in($s, fn () => FeePayment::orderBy('id')->get()->toJson()));
    }

    public function test_what_the_new_class_asks_is_not_asked_twice(): void
    {
        $s = $this->open();
        $this->in($s, function () use ($s) {
            FeeCategory::create(['name' => 'Session', 'amount' => '900.00', 'frequency' => 'yearly']);
            FeeCategory::create(['name' => 'Form', 'amount' => '100.00', 'frequency' => 'once']);
            // moved by hand in December: December and every later month belong to the new class
            $s['five']->update(['left_at' => '2026-12-10']); $s['six']->update(['enrolled_at' => '2026-12-10']);
        });
        $this->switchOn($s);
        $this->assertSame(['Tuition' => ['2026-12', ...$this->months(2027, 1, 3), ...$this->months(2026, 1, 11)], 'Session' => ['2027', '2026'], 'Form' => ['once']], $this->dues($s));
        // the next year: the class of 2027 is kept only when it is switched on itself
        $this->travelTo('2028-01-10 10:00:00');
        $this->in($s, function () use ($s) {
            $y = AcademicYear::create(['name' => '2028', 'start_date' => '2028-01-01', 'end_date' => '2028-12-31']);
            $s['y'][2027]->update(['is_current' => false]); $y->update(['is_current' => true]);
            $b = Batch::create(['program_id' => Program::create(['name' => 'Class 7', 'numeric_name' => 7])->id, 'name' => 'A', 'academic_year_id' => $y->id, 'has_groups' => false]);
            app(EnrollmentService::class)->end($s['six'], 'promoted');
            app(EnrollmentService::class)->enroll($s['st'], $b, ['enrolled_at' => '2028-01-01']);
        });
        $this->assertSame(['2028-01', ...$this->months(2026, 1, 11)], $this->dues($s)['Tuition']);
        $this->in($s, function () use ($s) { $p = app(\App\Services\Fees\PastYearDues::class); $d = $p->show($s['y'][2027]); $p->set($s['y'][2027], true, $d['students'], $d['total']); });
        $d = $this->dues($s);
        $this->assertSame(['2028-01', ...$this->months(2026, 1, 11), ...$this->months(2027)], $d['Tuition']);
        $this->assertSame(['2028', '2026', '2027'], $d['Session']);
        $this->assertSame(['once'], $d['Form']);
    }

    public function test_transport_months_stay_without_the_twelve_month_limit(): void
    {
        $s = $this->open();
        $bus = $this->in($s, function () use ($s) {
            $route = TransportRoute::create(['name' => 'R1', 'monthly_fee' => '300.00']);
            StudentTransport::create(['student_id' => $s['st']->id, 'route_id' => $route->id, 'started_on' => '2026-01-01', 'ended_on' => '2026-12-31']);
            return app(\App\Services\Transport\TransportService::class)->feeCategory()->name;
        });
        $this->assertSame($this->months(2026, 4), $this->dues($s)[$bus]);
        $this->see($s)->assertJsonPath('data.total', '6900.00');      // only what is added: January to March, 3 x 300
        $this->switchOn($s);
        $this->assertEqualsCanonicalizing($this->months(2026), $this->dues($s)[$bus]);
    }

    public function test_class_nine_of_an_examinee_keeps_its_own_switch(): void
    {
        $s = $this->open('yr3-nine', 'school', 9);      // class 9 in 2026, class 10 in 2027
        $this->switchOn($s);
        $this->assertContains('2026-05', $this->dues($s)['Tuition']);      // in class 10: not an examinee yet
        $this->travelTo('2028-01-10 10:00:00');
        $this->in($s, function () use ($s) { $s['y'][2027]->update(['is_current' => false]); AcademicYear::create(['name' => '2028', 'start_date' => '2028-01-01', 'end_date' => '2028-12-31', 'is_current' => true]); });
        $this->assertSame($this->months(2027), $this->dues($s)['Tuition']);
        $this->in($s, function () { $f = app(\App\Services\Fees\ExamineeFees::class); $d = $f->firstStage(); $f->setFirstStage(true, $d['students'], $d['total']); });
        $this->assertSame([...$this->months(2026), ...$this->months(2027)], $this->dues($s)['Tuition']);      // once, not twice
    }

    public function test_who_and_where(): void
    {
        $s = $this->open();
        $o = $this->open('yr3-other');
        foreach (['teacher', 'accountant', 'parent'] as $role) {
            $u = $this->makeUser($s['i'], $role);
            $this->api('GET', $s['host'], "fees/past-years/{$s['y'][2026]->id}", $u)->assertForbidden();
            $this->api('PUT', $s['host'], "fees/past-years/{$s['y'][2026]->id}", $u, ['on' => false])->assertForbidden();
        }
        $this->api('GET', $s['host'], "fees/past-years/{$o['y'][2026]->id}", $s['admin'])->assertNotFound();
        $this->see($s, 2027)->assertNotFound();      // not over yet
        $this->see($s, 2025)->assertNotFound();      // over for more than a year
        $this->switchOn($s);
        $this->assertSame(['Tuition' => $this->months(2027, 1, 3)], $this->dues($o));
        // whoever left the school without a new class is not in it
        $this->in($s, fn () => $s['six']->update(['status' => 'dropped']));
        $this->assertSame([], $this->dues($s));
        $this->see($s)->assertJsonPath('data.students', 0);
        // a coaching centre has no such switch
        $c = $this->open('yr3-coach', 'coaching');
        $this->api('GET', $c['host'], 'fees/past-years', $c['admin'])->assertOk()->assertJsonPath('data.years', []);
        $this->see($c)->assertNotFound();
    }
}
