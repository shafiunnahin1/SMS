<?php

namespace Tests\Feature\Academic;

use App\Models\{AcademicYear, Batch, Enrollment, FeeCategory, Program, Student, YearStudent};
use App\Services\EnrollmentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D317 NYA.1: a place in a coming year is confirmed by its promotion (when it needs one) and its admission payment (any amount),
// in either order; a repeat needs only the payment; the rest of a partial payment stays a due; the year switch takes confirmed places only.
class PlaceStatesTest extends TestCase
{
    use RefreshDatabase;

    private function school(): array
    {
        Queue::fake();
        $this->travelTo('2026-11-10 10:00:00');
        $i = $this->makeInstitution('places', 'school');
        $admin = $this->makeUser($i, 'admin');
        $s = Tenancy::as($i, function () {
            $adm = FeeCategory::create(['name' => 'ভর্তি ফি', 'amount' => 1000, 'frequency' => 'once', 'completes_admission' => true]);
            $y26 = AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
            $y27 = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31']);
            [$six, $seven] = [Program::create(['name' => '৬ষ্ঠ']), Program::create(['name' => '৭ম'])];
            $old = Batch::create(['program_id' => $six->id, 'name' => 'ক', 'academic_year_id' => $y26->id]);
            $st = [];
            foreach ([1, 2, 3] as $n) {
                $st[$n] = Student::create(['student_id' => "S-$n", 'guardian_phone' => "0171111111$n"]);
                app(EnrollmentService::class)->enroll($st[$n], $old, ['enrolled_at' => '2026-01-05']);
            }
            return compact('adm', 'y27', 'six', 'seven', 'st');
        });
        return [$i, $admin, $this->hostOf($i), $s];
    }

    private function pay($host, $admin, Student $st, string $amount): void
    {
        $line = collect($this->api('GET', $host, "fees/dues?student_id={$st->id}", $admin)->json('data.lines'))->first(fn ($l) => $l['enrollment_id'] === null);
        $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $st->id, 'payment_method' => 'cash', 'lines' => [['key' => $line['key'], 'paid_amount' => $amount]]])->assertCreated();
    }

    public function test_either_order_confirms_and_a_partial_payment_leaves_a_due(): void
    {
        [$i, $admin, $host, $s] = $this->school();
        $y = $s['y27']->id;
        $state = fn ($n) => Tenancy::as($i, fn () => YearStudent::where('student_id', $s['st'][$n]->id)->value('status'));
        // settle this year's dues first so only the place's admission fee is left
        foreach ($s['st'] as $st) {
            $now = collect($this->api('GET', $host, "fees/dues?student_id={$st->id}", $admin)->json('data.lines'))->map(fn ($l) => ['key' => $l['key']])->values()->all();
            if ($now) $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $st->id, 'payment_method' => 'cash', 'lines' => $now])->assertCreated();
        }

        // 1: admission before promotion - paid, then promoted
        $this->api('POST', $host, "academic/years/{$y}/students", $admin, ['student_id' => $s['st'][1]->id, 'program_id' => $s['seven']->id])->assertCreated()->assertJsonPath('data.status', 'waiting');
        $this->pay($host, $admin, $s['st'][1], '300');
        $this->assertSame('pending_paid', $state(1));
        $this->api('POST', $host, "academic/years/{$y}/promote", $admin, ['program_id' => $s['seven']->id, 'student_ids' => [$s['st'][1]->id]])->assertOk()->assertJsonPath('data.promoted', 1);
        $this->assertSame('confirmed', $state(1));

        // 2: promotion before admission - waits for a payment; a part payment confirms and the rest stays a due
        $this->api('POST', $host, "academic/years/{$y}/promote", $admin, ['program_id' => $s['seven']->id, 'student_ids' => [$s['st'][2]->id]])->assertOk();
        $this->assertSame('promoted_awaiting_admission', $state(2));
        $this->pay($host, $admin, $s['st'][2], '100');
        $this->assertSame('confirmed', $state(2));
        $left = collect($this->api('GET', $host, "fees/dues?student_id={$s['st'][2]->id}", $admin)->json('data.lines'))->firstWhere('fee_category_id', $s['adm']->id);
        $this->assertSame('900.00', $left['amount']);

        // 3: the same class again - no promotion, but the admission fee for the new year
        $this->api('POST', $host, "academic/years/{$y}/students", $admin, ['student_id' => $s['st'][3]->id, 'program_id' => $s['six']->id, 'source' => 'repeat'])
            ->assertCreated()->assertJsonPath('data.source', 'repeat')->assertJsonPath('data.status', 'waiting');
        $this->pay($host, $admin, $s['st'][3], '50');
        $this->assertSame('confirmed', $state(3));

        // the list shows the state and the promotion
        $rows = collect($this->api('GET', $host, "academic/years/{$y}/students", $admin)->json('data'))->keyBy(fn ($r) => $r['student']['id']);
        $this->assertSame(['confirmed', 'regular'], [$rows[$s['st'][2]->id]['status'], $rows[$s['st'][2]->id]['promotion_kind']]);
        $this->assertSame(['900.00', '700.00', '950.00'], [$rows[$s['st'][2]->id]['due'], $rows[$s['st'][1]->id]['due'], $rows[$s['st'][3]->id]['due']]);   // NYA.3 (E)
    }

    public function test_the_year_switch_takes_promoted_places_paid_or_not(): void
    {
        [$i, $admin, $host, $s] = $this->school();
        $y = $s['y27']->id;
        $this->api('POST', $host, "academic/years/{$y}/promote", $admin, ['program_id' => $s['seven']->id, 'student_ids' => [$s['st'][1]->id, $s['st'][2]->id]])->assertOk();
        $this->pay($host, $admin, $s['st'][1], '1000');
        Tenancy::as($i, function () use ($s) {
            $new = Batch::create(['program_id' => $s['seven']->id, 'name' => 'ক', 'academic_year_id' => $s['y27']->id]);
            YearStudent::query()->update(['batch_id' => $new->id]);
        });
        $this->travelTo('2027-01-01 00:25:00');
        $this->artisan('academic:switch-years')->assertSuccessful()->expectsOutputToContain('switched=1 enrolled=2 waiting=0 failed=0');
        Tenancy::as($i, function () use ($s) {
            $this->assertSame('active', YearStudent::where('student_id', $s['st'][1]->id)->value('status'));
            $this->assertSame('active', YearStudent::where('student_id', $s['st'][2]->id)->value('status'), 'unpaid: taken too, the fee stays a due (D399)');
            $this->assertSame(1, Enrollment::where('student_id', $s['st'][2]->id)->where('academic_year_id', $s['y27']->id)->count());
        });
    }

    public function test_a_newcomer_in_a_class_without_admission_fee_is_confirmed_at_once(): void
    {
        [$i, $admin, $host, $s] = $this->school();
        Tenancy::as($i, fn () => $s['adm']->update(['completes_admission' => false]));
        $new = Tenancy::as($i, fn () => Student::create(['student_id' => 'S-9', 'guardian_phone' => '01711111119']));
        $this->api('POST', $host, "academic/years/{$s['y27']->id}/students", $admin, ['student_id' => $new->id, 'program_id' => $s['seven']->id])
            ->assertCreated()->assertJsonPath('data.status', 'confirmed');
    }
}
