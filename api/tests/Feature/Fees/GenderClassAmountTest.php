<?php

namespace Tests\Feature\Fees;

use App\Models\{AcademicYear, Batch, FeeCategory, Program, Student};
use App\Services\EnrollmentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D324 FEE.1: a class amount may differ for boys and girls; no separate amount = everyone pays the same; a student without
// a gender (or `other`) pays the everyone amount. Synthetic data only.
class GenderClassAmountTest extends TestCase
{
    use RefreshDatabase;

    public function test_boys_and_girls_pay_their_own_class_amount(): void
    {
        Queue::fake();
        $this->travelTo('2026-11-10 10:00:00');
        $i = $this->makeInstitution('fee1school', 'school');
        $admin = $this->makeUser($i, 'admin');
        $host = $this->hostOf($i);
        [$cat, $six, $seven, $boy, $girl, $none] = Tenancy::as($i, function () {
            $cat = FeeCategory::create(['name' => 'সেশন ফি', 'amount' => 0, 'frequency' => 'once', 'applicable_to' => 'program_specific']);
            $y = AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
            [$six, $seven] = [Program::create(['name' => '৬ষ্ঠ']), Program::create(['name' => '৭ম'])];
            $b = Batch::create(['program_id' => $six->id, 'name' => 'ক', 'academic_year_id' => $y->id]);
            $mk = function (string $id, ?string $g) use ($b) {
                $s = Student::create(['student_id' => $id, 'guardian_phone' => '01700000000', 'gender' => $g]);
                app(EnrollmentService::class)->enroll($s, $b, ['enrolled_at' => '2026-01-05']);
                return $s;
            };
            return [$cat, $six, $seven, $mk('S-B', 'male'), $mk('S-G', 'female'), $mk('S-N', null)];
        });

        $put = fn (array $b) => $this->api('PUT', $host, "fees/categories/{$cat->id}/class-amounts", $admin, $b);
        $put(['program_ids' => [$six->id, $seven->id], 'amount' => '2000'])->assertOk();
        $put(['program_ids' => [$six->id], 'amount' => '1800', 'gender' => 'female'])->assertOk();
        $put(['program_ids' => [$six->id], 'amount' => '1', 'gender' => 'boys'])->assertStatus(422);

        $row = collect($this->api('GET', $host, "fees/categories/{$cat->id}/class-amounts", $admin)->assertOk()->json('data.classes'))->keyBy('name');
        $this->assertSame(['2000.00', null, '1800.00'], [$row['৬ষ্ঠ']['amount'], $row['৬ষ্ঠ']['amount_male'], $row['৬ষ্ঠ']['amount_female']]);
        $this->assertSame(['2000.00', null, null], [$row['৭ম']['amount'], $row['৭ম']['amount_male'], $row['৭ম']['amount_female']]);

        $due = fn (Student $s) => collect($this->api('GET', $host, "fees/dues?student_id={$s->id}", $admin)->json('data.lines'))->firstWhere('fee_category_id', $cat->id)['amount'] ?? null;
        $this->assertSame('2000.00', $due($boy));      // no boys' amount: the everyone amount
        $this->assertSame('1800.00', $due($girl));
        $this->assertSame('2000.00', $due($none));     // no gender: the everyone amount

        $put(['program_ids' => [$six->id], 'amount' => '2200', 'gender' => 'male'])->assertOk();
        $this->assertSame(['2200.00', '1800.00', '2000.00'], [$due($boy), $due($girl), $due($none)]);
        $put(['program_ids' => [$six->id], 'amount' => '0', 'gender' => 'male'])->assertOk();   // 0 for boys = not due for boys
        $this->assertNull($due($boy));
        $this->assertSame('1800.00', $due($girl));
    }
}
