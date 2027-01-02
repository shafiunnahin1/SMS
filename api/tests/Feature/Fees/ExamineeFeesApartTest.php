<?php

namespace Tests\Feature\Fees;

use App\Models\{AcademicYear, AuditLog, Batch, FeeCategory, Institution, Program, Student, StudentTransport, TransportRoute};
use App\Services\{EnrollmentService, FeeService};
use App\Services\Transport\TransportService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D402 BRD.5: the fee switches of the SSC and of the HSC examinees are apart. Today is 10 March 2027; S = an SSC, H = an HSC examinee of 2026.
class ExamineeFeesApartTest extends TestCase
{
    use RefreshDatabase;

    private function open(bool $hsc = true): array
    {
        Queue::fake();
        $this->travelTo('2027-03-10 10:00:00');
        $i = $this->makeInstitution('apart', 'college');
        $s = ['i' => $i, 'admin' => $this->makeUser($i, 'admin'), 'host' => $this->hostOf($i)];
        return $s + Tenancy::as($i, function () use ($hsc) {
            $y = [];
            foreach ([2025, 2026, 2027] as $n) $y[$n] = AcademicYear::create(['name' => (string) $n, 'start_date' => "$n-01-01", 'end_date' => "$n-12-31", 'is_current' => $n === 2027]);
            FeeCategory::create(['name' => 'Tuition', 'amount' => '500.00', 'frequency' => 'monthly']);
            app(TransportService::class)->feeCategory();
            $route = TransportRoute::create(['name' => 'R1', 'monthly_fee' => '300.00']);
            $svc = app(EnrollmentService::class);
            $st = [];
            foreach (['S' => 9] + ($hsc ? ['H' => 11] : []) as $code => $n) {
                $b = fn ($class, $year) => Batch::create(['program_id' => Program::create(['name' => "Class $class", 'numeric_name' => $class])->id, 'name' => 'A', 'academic_year_id' => $y[$year]->id, 'has_groups' => false]);
                $st[$code] = Student::create(['student_id' => $code, 'guardian_phone' => '017111112' . $n . '0']);
                $first = $svc->enroll($st[$code], $b($n, 2025), ['enrolled_at' => '2025-01-01']);
                $svc->end($first, 'promoted'); $first->update(['left_at' => '2026-01-02']);
                $svc->enroll($st[$code], $b($n + 1, 2026), ['enrolled_at' => '2026-01-01']);
                StudentTransport::create(['student_id' => $st[$code]->id, 'route_id' => $route->id, 'started_on' => '2026-12-01']);
            }
            return ['st' => $st, 'lab' => FeeCategory::create(['name' => 'Lab', 'amount' => '50.00', 'frequency' => 'monthly']), 'bus' => FeeCategory::where('name', TransportService::FEE_CATEGORY)->first()];
        });
    }

    private function in(array $s, callable $fn) { return Tenancy::as(Institution::find($s['i']->id), $fn); }

    private function call_(array $s, string $method, string $path, array $d = []) { return $this->api($method, $s['host'], "fees/examinees$path", $s['admin'], $d); }

    /** the unpaid periods of one head */
    private function owes(array $s, string $who, FeeCategory|string $c, string $from = '2027'): array
    {
        $name = is_string($c) ? $c : $c->name;
        return $this->in($s, fn () => app(FeeService::class)->dueLines($s['st'][$who]->fresh())->where('category', $name)->pluck('period')->filter(fn ($p) => $p >= $from)->values()->all());
    }

    public function test_a_fee_is_switched_for_one_exam_only(): void
    {
        $s = $this->open();
        $this->call_($s, 'GET', '')->assertOk()->assertJsonPath('data.exams', [['exam' => 'ssc', 'students' => 1, 'first_stage' => false], ['exam' => 'hsc', 'students' => 1, 'first_stage' => false]]);
        $this->call_($s, 'PUT', "/heads/{$s['lab']->id}", ['on' => true, 'exam' => 'jsc'])->assertStatus(422);
        foreach (['lab', 'bus'] as $c) $this->call_($s, 'PUT', "/heads/{$s[$c]->id}", ['on' => true, 'exam' => 'hsc'])->assertOk();
        foreach (['lab', 'bus'] as $c) {
            $this->assertSame([], $this->owes($s, 'S', $s[$c]), $c);
            $this->assertSame(['2027-03'], $this->owes($s, 'H', $s[$c]), $c);
        }
        // SSC on a month later; HSC off: the SSC examinees go on
        $this->travelTo('2027-04-05 10:00:00');
        $set = fn (bool $on, string $exam) => $this->in($s, fn () => app(\App\Services\Fees\ExamineeFees::class)->setHead($s['lab'], $on, $exam));
        $set(true, 'ssc'); $set(false, 'hsc');
        $this->travelTo('2027-06-05 10:00:00');
        $this->assertSame(['2027-04', '2027-05', '2027-06'], $this->owes($s, 'S', $s['lab']));
        $this->assertSame(['2027-03', '2027-04'], $this->owes($s, 'H', $s['lab']));
        $this->assertSame(['hsc', 'hsc', 'ssc', 'hsc'], $this->in($s, fn () => AuditLog::where('action', 'examinee_fees.head')->orderBy('id')->get()->map(fn ($l) => $l->new_data['exam'])->all()));
    }

    public function test_what_was_on_for_both_stays_on_for_both(): void
    {
        $s = $this->open();
        $this->in($s, function () use ($s) {
            $i = Institution::find($s['i']->id);
            $i->update(['settings' => ['examinee_fees' => ['heads' => [$s['lab']->id => [['from' => '2027-02-01', 'to' => null]]], 'first_stage' => true]] + ($i->settings ?? [])]);
        });
        foreach (['S', 'H'] as $who) {
            $this->assertSame(['2027-02', '2027-03'], $this->owes($s, $who, $s['lab']), $who);
            $this->assertSame('2025-01', $this->owes($s, $who, 'Tuition', '2025')[0], $who);
        }
        $this->call_($s, 'PUT', "/heads/{$s['lab']->id}", ['on' => false, 'exam' => 'ssc'])->assertOk();
        $since = collect($this->call_($s, 'GET', '')->assertJsonPath('data.exams.0.first_stage', true)->json('data.heads'))->firstWhere('name', 'Lab')['since'];
        $this->assertSame(['ssc' => null, 'hsc' => '2027-02-01'], $since);
        $this->assertSame(['2027-02', '2027-03'], $this->owes($s, 'S', $s['lab']));      // the months it was on stay
    }

    public function test_the_first_stage_dues_of_one_exam_by_its_own_numbers(): void
    {
        $s = $this->open();
        $ssc = $this->call_($s, 'GET', '/first-stage?exam=ssc')->assertOk()->assertJsonPath('data.students', 1)->assertJsonPath('data.rows.0.student_id', 'S')->json('data');
        $both = $this->call_($s, 'GET', '/first-stage')->assertJsonPath('data.students', 2)->json('data');
        $put = fn (array $seen, array $d) => $this->call_($s, 'PUT', '/first-stage', $d + ['students' => $seen['students'], 'total' => $seen['total']]);
        $put($both, ['on' => true, 'exam' => 'ssc'])->assertStatus(409);
        $put($ssc, ['on' => true, 'exam' => 'ssc'])->assertOk()->assertJsonPath('data.exams.0.first_stage', true)->assertJsonPath('data.exams.1.first_stage', false);
        $this->assertSame('2025-01', $this->owes($s, 'S', 'Tuition', '2025')[0]);
        $this->assertSame('2026-01', $this->owes($s, 'H', 'Tuition', '2025')[0]);
        $this->call_($s, 'GET', '/first-stage?exam=hsc')->assertJsonPath('data.on', false)->assertJsonPath('data.rows.0.student_id', 'H');
    }

    public function test_an_exam_without_examinees_is_shown_only_while_a_switch_is_on(): void
    {
        $s = $this->open(false);
        $exams = fn () => array_column($this->call_($s, 'GET', '')->assertOk()->json('data.exams'), 'exam');
        $this->assertSame(['ssc'], $exams());
        $put = fn (bool $on) => $this->call_($s, 'PUT', "/heads/{$s['lab']->id}", ['on' => $on, 'exam' => 'hsc'])->assertOk();
        $put(true);
        $this->assertSame(['ssc', 'hsc'], $exams());
        $put(false);
        $this->assertSame(['ssc'], $exams());
    }
}
