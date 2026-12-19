<?php

namespace Tests\Feature\Fees;

use App\Models\{AcademicYear, Batch, FeeCategory, Program, Student};
use App\Services\EnrollmentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D304 FCS.1: a fee head's amount per class, several classes at once; the student's due follows the class amount
class ClassAmountTest extends TestCase
{
    use RefreshDatabase;

    public function test_class_amounts_for_several_classes_and_the_due(): void
    {
        Queue::fake();
        $this->travelTo('2026-11-10 10:00:00');
        $i = $this->makeInstitution('fcsschool', 'school');
        $admin = $this->makeUser($i, 'admin');
        $host = $this->hostOf($i);
        [$cat, $y26, $six, $seven, $eight, $student] = Tenancy::as($i, function () {
            $cat = FeeCategory::create(['name' => 'ভর্তি ফি', 'amount' => 0, 'frequency' => 'once', 'applicable_to' => 'program_specific']);
            $y26 = AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
            [$six, $seven, $eight] = [Program::create(['name' => '৬ষ্ঠ']), Program::create(['name' => '৭ম']), Program::create(['name' => '৮ম'])];
            $s = Student::create(['student_id' => 'S-1', 'guardian_phone' => '01711111111']);
            app(EnrollmentService::class)->enroll($s, Batch::create(['program_id' => $seven->id, 'name' => 'ক', 'academic_year_id' => $y26->id]), ['enrolled_at' => '2026-01-05']);
            return [$cat, $y26, $six, $seven, $eight, $s];
        });

        $this->api('PUT', $host, "fees/categories/{$cat->id}/class-amounts", $this->makeUser($i, 'accountant'), ['program_ids' => [$six->id], 'amount' => 1])->assertForbidden();
        $this->api('PUT', $host, "fees/categories/{$cat->id}/class-amounts", $admin, ['program_ids' => [$six->id], 'amount' => '1.234'])->assertStatus(422);
        $this->api('PUT', $host, "fees/categories/{$cat->id}/class-amounts", $admin, ['program_ids' => [$six->id, $seven->id], 'amount' => '1500'])->assertOk();
        $this->api('PUT', $host, "fees/categories/{$cat->id}/class-amounts", $admin, ['program_ids' => [$eight->id], 'amount' => '2000.50'])->assertOk();
        $classes = collect($this->api('GET', $host, "fees/categories/{$cat->id}/class-amounts", $admin)->assertOk()->json('data.classes'))->pluck('amount', 'name')->all();
        $this->assertSame(['৬ষ্ঠ' => '1500.00', '৭ম' => '1500.00', '৮ম' => '2000.50'], $classes);

        $due = fn () => collect($this->api('GET', $host, "fees/dues?student_id={$student->id}", $admin)->json('data.lines'))->firstWhere('fee_category_id', $cat->id);
        $this->assertSame('1500.00', $due()['amount']);

        // a year's own amount beats the every-year amount; 0 = the head does not apply; another year is untouched
        $this->api('PUT', $host, "fees/categories/{$cat->id}/class-amounts", $admin, ['academic_year_id' => $y26->id, 'program_ids' => [$seven->id], 'amount' => '1800'])->assertOk()
            ->assertJsonPath('data.academic_year_id', $y26->id);
        $this->assertSame('1800.00', $due()['amount']);
        $this->api('PUT', $host, "fees/categories/{$cat->id}/class-amounts", $admin, ['academic_year_id' => $y26->id, 'program_ids' => [$seven->id], 'amount' => 0])->assertOk();
        $this->assertNull($due());
        $this->assertSame('1500.00', collect($this->api('GET', $host, "fees/categories/{$cat->id}/class-amounts", $admin)->json('data.classes'))->firstWhere('name', '৭ম')['amount']);
        $this->api('PUT', $host, "fees/categories/{$cat->id}/class-amounts", $admin, ['academic_year_id' => 999999, 'program_ids' => [$seven->id], 'amount' => 1])->assertStatus(422);
    }
}
