<?php

namespace Tests\Feature\Fees;

use App\Models\{AcademicGroup, AcademicYear, FeeCategory, FeePayment, Program, Student, YearStudent};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// Owner 2026-12-19: a receipt showed class and roll "—" for a student whose class place is a year_students row (admitted or
// promoted, no section enrollment yet). Class and roll come from the payment date's academic year (enrollment, else place),
// then the fee's year as D329. A cancelled place is ignored. Synthetic data only.
class ReceiptPlaceTest extends TestCase
{
    use RefreshDatabase;

    private function receipt(string $month, callable $places): array
    {
        Queue::fake();
        $this->travelTo('2026-12-14 10:00:00');
        $i = $this->makeInstitution('rplace', 'school');
        $admin = $this->makeUser($i, 'admin');
        $line = Tenancy::as($i, function () use ($admin, $month, $places) {
            $fee = FeeCategory::create(['name' => 'Session charge', 'amount' => 500, 'frequency' => 'yearly']);
            $y26 = AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
            $y27 = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31']);
            $s = Student::create(['student_id' => 'S-P1', 'guardian_phone' => '01711111111']);
            $places($s, $y26, $y27);
            return FeePayment::create(['student_id' => $s->id, 'fee_category_id' => $fee->id, 'month' => $month, 'amount' => 500, 'discount' => 0,
                'paid_amount' => 500, 'payment_method' => 'cash', 'paid_at' => now(), 'status' => 'paid', 'receipt_no' => 'RPL-1', 'line_no' => 1,
                'collected_by' => $admin->id]);
        });
        return $this->api('GET', $this->hostOf($i), "fees/receipt/{$line->id}?format=json", $admin)->assertOk()->json('data');
    }

    private static function place(Student $s, AcademicYear $y, string $class, int $roll, string $status = 'waiting'): void
    {
        YearStudent::create(['academic_year_id' => $y->id, 'program_id' => Program::create(['name' => $class])->id, 'student_id' => $s->id,
            'source' => 'admission', 'roll_no' => $roll, 'status' => $status, 'admitted_at' => '2026-12-01']);
    }

    public function test_the_payment_years_place_gives_class_and_roll(): void
    {
        $r = $this->receipt('2027', function ($s, $y26, $y27) { self::place($s, $y26, 'Nine', 3); self::place($s, $y27, 'Ten', 8); });
        $this->assertSame(['Nine', 3], [$r['class'], $r['roll']], 'the payment date\'s year first');
    }

    public function test_with_nothing_in_the_payment_year_the_fee_years_place(): void
    {
        $r = $this->receipt('2027', function ($s, $y26, $y27) { self::place($s, $y26, 'Nine', 3, 'cancelled'); self::place($s, $y27, 'Ten', 8); });
        $this->assertSame(['Ten', 8], [$r['class'], $r['roll']], 'a cancelled place is ignored; then the fee year (D329)');
    }

    public function test_no_place_and_no_enrollment_stays_empty(): void
    {
        $r = $this->receipt('2027', fn () => null);
        $this->assertNull($r['class']);
        $this->assertNull($r['roll']);
    }

    public function test_the_group_comes_with_the_class(): void
    {
        $r = $this->receipt('2027', function ($s, $y26) {
            $p = Program::create(['name' => 'Nine', 'has_groups' => true]);
            $g = AcademicGroup::create(['name' => 'Science']);
            YearStudent::create(['academic_year_id' => $y26->id, 'program_id' => $p->id, 'group_id' => $g->id, 'student_id' => $s->id,
                'source' => 'admission', 'roll_no' => 5, 'status' => 'active', 'admitted_at' => '2026-01-05']);
        });
        $this->assertSame(['Nine', 'Science', null, 5], [$r['class'], $r['group'], $r['section'], $r['roll']], 'group shown, no section');
    }

    public function test_a_class_without_groups_has_no_group(): void
    {
        $r = $this->receipt('2027', function ($s, $y26) { self::place($s, $y26, 'Six', 2); });
        $this->assertSame(['Six', null, 2], [$r['class'], $r['group'], $r['roll']]);
    }
}
