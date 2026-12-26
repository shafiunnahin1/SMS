<?php

namespace Tests\Feature\Fees;

use App\Models\{AcademicYear, Batch, FeeCategory, FeePayment, Program, Student, YearStudent};
use App\Services\EnrollmentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D305 FCS.2: a place in a coming academic year owes that year's admission fees at the normal counter, before the year starts;
// once the place becomes an enrollment, the same fee is not charged again.
class NextYearAdmissionFeeTest extends TestCase
{
    use RefreshDatabase;

    public function test_admission_fee_of_a_place_in_the_coming_year(): void
    {
        Queue::fake();
        $this->travelTo('2026-11-10 10:00:00');
        $i = $this->makeInstitution('nyfee', 'school');
        $admin = $this->makeUser($i, 'admin');
        $host = $this->hostOf($i);
        [$adm, $session, $y27, $seven, $student] = Tenancy::as($i, function () {
            $adm = FeeCategory::create(['name' => 'ভর্তি ফি', 'amount' => 0, 'frequency' => 'once', 'applicable_to' => 'program_specific', 'completes_admission' => true]);
            $session = FeeCategory::create(['name' => 'সেশন ফি', 'amount' => 700, 'frequency' => 'yearly', 'completes_admission' => true]);
            FeeCategory::create(['name' => 'বেতন', 'amount' => 500, 'frequency' => 'monthly']);
            $y26 = AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
            $y27 = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31']);
            [$six, $seven] = [Program::create(['name' => '৬ষ্ঠ']), Program::create(['name' => '৭ম'])];
            $s = Student::create(['student_id' => 'S-1', 'guardian_phone' => '01711111111']);
            app(EnrollmentService::class)->enroll($s, Batch::create(['program_id' => $six->id, 'name' => 'ক', 'academic_year_id' => $y26->id]), ['enrolled_at' => '2026-01-05']);
            return [$adm, $session, $y27, $seven, $s];
        });
        // the current year's fees are settled, so only the coming year's dues remain
        $lines = fn () => collect($this->api('GET', $host, "fees/dues?student_id={$student->id}", $admin)->assertOk()->json('data.lines'));
        $now = $lines()->map(fn ($l) => ['key' => $l['key']])->values()->all();
        $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $student->id, 'payment_method' => 'cash', 'lines' => $now])->assertCreated();
        $this->assertCount(0, $lines());

        $this->api('PUT', $host, "fees/categories/{$adm->id}/class-amounts", $admin, ['academic_year_id' => $y27->id, 'program_ids' => [$seven->id], 'amount' => '1200'])->assertOk();
        $this->api('POST', $host, "academic/years/{$y27->id}/promote", $admin, ['program_id' => $seven->id, 'student_ids' => [$student->id]])->assertOk();

        // the place owes the class admission fee of 2027 and the session fee; no monthly fee before the year starts
        $due = $lines()->sortBy('fee_category_id')->values();
        $this->assertSame([[$adm->id, 'once', '1200.00', null], [$session->id, '2027', '700.00', null]],
            $due->map(fn ($l) => [$l['fee_category_id'], $l['period'], $l['amount'], $l['enrollment_id']])->all());
        $this->assertSame('2027', $due[0]['academic_year']);

        // paid at the normal counter on one receipt; part of the session fee first
        $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $student->id, 'payment_method' => 'cash',
            'lines' => [['key' => $due[0]['key']], ['key' => $due[1]['key'], 'paid_amount' => '200']]])->assertCreated();
        $this->assertSame([[$session->id, '500.00']], $lines()->map(fn ($l) => [$l['fee_category_id'], $l['amount']])->all());
        $this->assertSame(2, Tenancy::as($i, fn () => FeePayment::whereNull('enrollment_id')->whereNull('batch_id')->count()));

        // the year starts and the place becomes an enrollment (AY.5): the admission fee is not charged again
        $this->travelTo('2027-01-10 10:00:00');
        Tenancy::as($i, function () use ($y27, $seven, $student) {
            $ys = YearStudent::where('student_id', $student->id)->firstOrFail();
            $student->enrollments()->update(['status' => 'completed']);
            $e = app(EnrollmentService::class)->enroll($student, Batch::create(['program_id' => $seven->id, 'name' => 'ক', 'academic_year_id' => $y27->id]), ['enrolled_at' => '2027-01-02']);
            $ys->update(['status' => 'active', 'enrollment_id' => $e->id]);
        });
        $after = $lines()->pluck('amount', 'fee_category_id');
        $this->assertFalse($after->has($adm->id), 'paid for the place');
        $this->assertSame('500.00', $after[$session->id], 'the rest of the session fee only');
    }
}
