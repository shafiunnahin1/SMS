<?php

namespace Tests\Feature\Fees;

use App\Models\{Batch, Enrollment, FeeCategory, FeeStructure, Program};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D324 FEE.3: the admission and promotion forms fill "মাসিক বেতন" with the class amount (GET /batches/{id} monthly_amounts,
// boys / girls / everyone); a different amount is the student's own fee (enrollments.fee_override). Synthetic data only.
class OwnMonthlyFeeTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_class_amount_fills_the_form_and_an_own_fee_is_kept_at_admission_and_promotion(): void
    {
        $this->travelTo('2026-11-10 10:00:00');
        $s = $this->school('fee3');
        [$h, $admin] = [$s['host'], $s['admin']];
        [$next, $tuition] = Tenancy::as($s['i'], function () {
            $tuition = FeeCategory::create(['name' => 'মাসিক বেতন', 'amount' => 500, 'frequency' => 'monthly', 'applicable_to' => 'all']);
            $p = Program::create(['name' => 'Class 11']);
            FeeStructure::create(['program_id' => $p->id, 'batch_id' => 0, 'fee_category_id' => $tuition->id, 'academic_year_id' => 0, 'gender' => 'all', 'amount' => 900]);
            FeeStructure::create(['program_id' => $p->id, 'batch_id' => 0, 'fee_category_id' => $tuition->id, 'academic_year_id' => 0, 'gender' => 'female', 'amount' => 850]);
            return [Batch::create(['program_id' => $p->id, 'name' => 'A']), $tuition];
        });

        $this->assertSame(['all' => '900.00', 'male' => '900.00', 'female' => '850.00'], $this->api('GET', $h, "batches/{$next->id}", $admin)->assertOk()->json('monthly_amounts'));
        $this->assertSame(['all' => '500.00', 'male' => '500.00', 'female' => '500.00'], $this->api('GET', $h, "batches/{$s['a']->id}", $admin)->json('monthly_amounts'));

        // admission: an own fee is kept and charged; none = the class amount
        $own = $this->api('POST', $h, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'Own Fixture', 'batch_id' => $next->id, 'fee_override' => '750'])->assertCreated()->json('data.id');
        $plain = $this->api('POST', $h, 'students', $admin, ['gender' => 'female', 'religion' => 'islam', 'name' => 'Plain Fixture', 'batch_id' => $next->id])->assertCreated()->json('data.id');
        $monthly = fn (int $id) => collect($this->api('GET', $h, "fees/dues?student_id={$id}", $admin)->json('data.lines'))->firstWhere('fee_category_id', $tuition->id)['amount'] ?? null;
        $this->assertSame('750.00', $monthly($own));
        $this->assertSame('850.00', $monthly($plain));

        // promotion: Mine gets an own fee in the new section, Other follows the class amount
        $this->api('POST', $h, 'students/promote', $admin, ['student_ids' => [$s['mine']->id], 'to_batch_id' => $next->id, 'fee_overrides' => [$s['mine']->id => 'x']])->assertStatus(422);
        $this->api('POST', $h, 'students/promote', $admin, ['student_ids' => [$s['mine']->id, $s['other']->id], 'to_batch_id' => $next->id, 'fee_overrides' => [$s['mine']->id => '650.50']])
            ->assertOk()->assertJsonPath('data.promoted', 2);
        Tenancy::as($s['i'], function () use ($s, $next) {
            $fee = fn ($st) => Enrollment::where('student_id', $st->id)->where('batch_id', $next->id)->value('fee_override');
            $this->assertSame('650.50', (string) $fee($s['mine']));
            $this->assertNull($fee($s['other']));
        });
        $this->assertSame('650.50', $monthly($s['mine']->id));
        $this->assertSame('900.00', $monthly($s['other']->id));

        // the profile's history: each class/section with what it charged (own fee or the class amount); staff never see it
        $hist = collect($this->api('GET', $h, "students/{$s['mine']->id}/enrollments", $admin)->assertOk()->json('data'))->keyBy('status');
        $this->assertSame(['650.50', true], [$hist['active']['monthly_fee'], $hist['active']['monthly_fee_own']]);
        $this->assertSame(['500.00', false], [$hist['promoted']['monthly_fee'], $hist['promoted']['monthly_fee_own']]);
        // changing it later from the profile, and back to the class amount
        $eid = $hist['active']['id'];
        $this->api('PUT', $h, "enrollments/{$eid}", $admin, ['fee_override' => '600'])->assertOk();
        $this->assertSame('600.00', $monthly($s['mine']->id));
        $this->api('PUT', $h, "enrollments/{$eid}", $admin, ['fee_override' => null])->assertOk();
        $this->assertSame('900.00', $monthly($s['mine']->id));

        // another institution's section is not found
        $o = $this->school('fee3other');
        $this->api('GET', $o['host'], "batches/{$next->id}", $o['admin'])->assertNotFound();
    }
}
