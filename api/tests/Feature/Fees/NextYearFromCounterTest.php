<?php

namespace Tests\Feature\Fees;

use App\Models\{AcademicYear, Batch, FeeCategory, FeePayment, Program, Student, YearStudent};
use App\Services\EnrollmentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D347 YE.1: next-year admission from the fee counter - the preview writes nothing; money on the new lines creates the place in the
// receipt's transaction (same class = repeat, another = admission); no money = nothing saved; an existing place is never doubled.
class NextYearFromCounterTest extends TestCase
{
    use RefreshDatabase;

    private function school(string $slug = 'nyc'): array
    {
        Queue::fake();
        $this->travelTo('2026-11-10 10:00:00');
        $i = $this->makeInstitution($slug, 'school');
        $admin = $this->makeUser($i, 'admin');
        $s = Tenancy::as($i, function () {
            $adm = FeeCategory::create(['name' => 'সেশন ফি', 'amount' => 1000, 'frequency' => 'yearly', 'completes_admission' => true]);
            $y26 = AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
            $y27 = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31']);
            [$six, $seven] = [Program::create(['name' => 'Class 6', 'numeric_name' => 6]), Program::create(['name' => 'Class 7', 'numeric_name' => 7])];
            $old = Batch::create(['program_id' => $six->id, 'name' => 'A', 'academic_year_id' => $y26->id]);
            $st = [];
            foreach ([1, 2] as $n) {
                $st[$n] = Student::create(['student_id' => "S-$n", 'guardian_phone' => "0171111111$n"]);
                app(EnrollmentService::class)->enroll($st[$n], $old, ['enrolled_at' => '2026-01-05']);
            }
            return compact('adm', 'y27', 'six', 'seven', 'st');
        });
        return [$i, $admin, $this->hostOf($i), $s];
    }

    public function test_preview_picks_the_next_class_and_writes_nothing(): void
    {
        [$i, $admin, $host, $s] = $this->school();
        $r = $this->api('GET', $host, "fees/next-year-preview?student_id={$s['st'][1]->id}", $admin)->assertOk();
        $r->assertJsonPath('data.academic_year.name', '2027')->assertJsonPath('data.program_id', $s['seven']->id)->assertJsonPath('data.current_program_id', $s['six']->id);
        $this->assertSame([['new:' . $s['adm']->id . ':2027', '1000.00']], collect($r->json('data.lines'))->map(fn ($l) => [$l['key'], $l['amount']])->all());
        $this->api('GET', $host, "fees/next-year-preview?student_id={$s['st'][1]->id}&program_id={$s['six']->id}", $admin)->assertOk()->assertJsonPath('data.program_id', $s['six']->id);
        $this->assertSame(0, Tenancy::as($i, fn () => YearStudent::count() + FeePayment::count()));
    }

    public function test_money_on_the_new_lines_creates_the_place_with_the_receipt(): void
    {
        [$i, $admin, $host, $s] = $this->school();
        $key = 'new:' . $s['adm']->id . ':2027';
        // next class = admission; a part payment confirms, the rest stays a due of that place
        $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $s['st'][1]->id, 'payment_method' => 'cash', 'keys' => [$key], 'paid' => '300',
            'next_year' => ['program_id' => $s['seven']->id]])->assertCreated();
        $p = Tenancy::as($i, fn () => YearStudent::where('student_id', $s['st'][1]->id)->first());
        $this->assertSame(['admission', $s['seven']->id], [$p->source, (int) $p->program_id]);
        $this->assertContains($p->status, YearStudent::OPEN);
        $left = collect($this->api('GET', $host, "fees/dues?student_id={$s['st'][1]->id}", $admin)->json('data.lines'))->firstWhere('key', "y{$p->id}:{$s['adm']->id}:2027");
        $this->assertSame('700.00', $left['amount']);
        // the same class = repeat (per-line form)
        $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $s['st'][2]->id, 'payment_method' => 'cash', 'lines' => [['key' => $key, 'paid_amount' => '1000']],
            'next_year' => ['program_id' => $s['six']->id]])->assertCreated();
        $q = Tenancy::as($i, fn () => YearStudent::where('student_id', $s['st'][2]->id)->first());
        $this->assertSame(['repeat', 'confirmed'], [$q->source, $q->status]);
        // a place that exists now: the preview says so, and a second next-year receipt uses it (no second place)
        $this->api('GET', $host, "fees/next-year-preview?student_id={$s['st'][1]->id}", $admin)->assertOk()->assertJsonPath('data.reason', 'placed');
        $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $s['st'][1]->id, 'payment_method' => 'cash', 'keys' => [$key], 'paid' => '100',
            'next_year' => ['program_id' => $s['seven']->id]])->assertCreated();
        $this->assertSame(1, Tenancy::as($i, fn () => YearStudent::where('student_id', $s['st'][1]->id)->count()));
    }

    public function test_no_money_on_the_new_lines_saves_nothing(): void
    {
        [$i, $admin, $host, $s] = $this->school();
        $now = collect($this->api('GET', $host, "fees/dues?student_id={$s['st'][1]->id}", $admin)->json('data.lines'))->pluck('key')->all();
        $this->assertNotEmpty($now);
        // only this year's dues are paid (oldest first), nothing reaches the new line: refused, no receipt and no place
        $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $s['st'][1]->id, 'payment_method' => 'cash', 'keys' => [...$now, 'new:' . $s['adm']->id . ':2027'], 'paid' => '1',
            'next_year' => ['program_id' => $s['seven']->id]])->assertStatus(422)->assertJsonPath('error', 'next_year_needs_payment');
        $this->assertSame(0, Tenancy::as($i, fn () => YearStudent::count() + FeePayment::count()));
    }

    public function test_another_institution_is_refused(): void
    {
        [, $admin, $host, $s] = $this->school();
        [, , , $o] = $this->school('nyc-other');
        $this->api('GET', $host, "fees/next-year-preview?student_id={$o['st'][1]->id}", $admin)->assertStatus(422);
        $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $s['st'][1]->id, 'payment_method' => 'cash', 'keys' => ['new:' . $s['adm']->id . ':2027'], 'paid' => '10',
            'next_year' => ['program_id' => $o['seven']->id]])->assertStatus(422);
    }
}
