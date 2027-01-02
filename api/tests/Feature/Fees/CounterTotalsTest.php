<?php

namespace Tests\Feature\Fees;

use App\Models\{AcademicYear, Batch, FeeCategory, FeePayment, FeeReceiptCarry, Program, Student};
use App\Services\EnrollmentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D324 FEE.2: the counter by totals - one paid and one discount amount over the ticked dues; the balance stays on the receipt and
// the next receipt carries it, closing the earlier one. Owner example: session fee 1500, paid 500, discount 200 -> 800 due.
class CounterTotalsTest extends TestCase
{
    use RefreshDatabase;

    private function setUpSchool(): array
    {
        Queue::fake();
        $this->travelTo('2026-03-10 10:00:00');
        $i = $this->makeInstitution('fee2school', 'school');
        [$session, $tuition, $exam, $student] = Tenancy::as($i, function () {
            $session = FeeCategory::create(['name' => 'সেশন ফি', 'amount' => 1500, 'frequency' => 'once']);
            $tuition = FeeCategory::create(['name' => 'মাসিক বেতন', 'amount' => 500, 'frequency' => 'monthly']);
            $exam = FeeCategory::create(['name' => 'পরীক্ষার ফি', 'amount' => 550, 'frequency' => 'once']);
            $y = AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
            $b = Batch::create(['program_id' => Program::create(['name' => '৬ষ্ঠ'])->id, 'name' => 'ক', 'academic_year_id' => $y->id]);
            $s = Student::create(['student_id' => 'S-77', 'guardian_phone' => '01700000000', 'gender' => 'male']);
            app(EnrollmentService::class)->enroll($s, $b, ['enrolled_at' => '2026-01-05']);
            return [$session, $tuition, $exam, $s];
        });
        return [$i, $this->makeUser($i, 'admin'), $this->hostOf($i), $session, $tuition, $exam, $student];
    }

    public function test_paid_and_discount_leave_a_balance_that_the_next_receipt_carries(): void
    {
        [$i, $admin, $host, $session, $tuition, $exam, $student] = $this->setUpSchool();
        $dues = fn () => collect($this->api('GET', $host, "fees/dues?student_id={$student->id}", $admin)->assertOk()->json('data.lines'));
        $sessionKey = $dues()->firstWhere('fee_category_id', $session->id)['key'];

        // 1500 session fee: 500 paid, 200 discount -> 800 left on this receipt
        $r1 = $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $student->id, 'payment_method' => 'cash', 'keys' => [$sessionKey], 'paid' => '500', 'discount' => '200'])
            ->assertCreated()->json('data');
        $this->assertSame(['1500.00', '200.00', '500.00', '800.00', null], [$r1['dues_total'], $r1['discount_total'], $r1['total'], $r1['balance'], $r1['carried_to']]);
        $left = $dues()->firstWhere('fee_category_id', $session->id);
        $this->assertSame(['800.00', $r1['receipt_no'], 'once'], [$left['amount'], $left['receipt_no'], $left['frequency']]);

        // paid + discount above the ticked total, a negative amount, nothing at all: refused, nothing saved
        $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $student->id, 'payment_method' => 'cash', 'keys' => [$sessionKey], 'paid' => '800', 'discount' => '1'])->assertStatus(422);
        $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $student->id, 'payment_method' => 'cash', 'keys' => [$sessionKey], 'paid' => '0', 'discount' => '0'])->assertStatus(422);
        $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $student->id, 'payment_method' => 'cash', 'keys' => [$sessionKey], 'paid' => '-5'])->assertStatus(422);
        $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $student->id, 'payment_method' => 'cash', 'keys' => ['999:1:once'], 'paid' => '5'])->assertStatus(422);
        $this->assertSame(1, Tenancy::as($i, fn () => FeePayment::count()));

        // next time: the earlier balance (800, receipt 1), three months' fee (1500) and the exam fee (550); 2000 paid, 100 discount
        $all = $dues();
        $this->assertSame(['800.00', '500.00', '500.00', '500.00', '550.00'], $all->sortBy(fn ($d) => [$d['receipt_no'] ? 0 : 1, $d['period']])->pluck('amount')->values()->all());
        $r2 = $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $student->id, 'payment_method' => 'cash', 'keys' => $all->pluck('key')->all(), 'paid' => '2000', 'discount' => '100'])
            ->assertCreated()->json('data');
        $this->assertSame(['2850.00', '2000.00', '750.00'], [$r2['dues_total'], $r2['total'], $r2['balance']]);
        $this->assertSame([['receipt_no' => $r1['receipt_no'], 'amount' => '800.00']], $r2['carried_from']);
        // oldest first: the 800 balance, then January, February, March paid in full; the 100 discount on what was left
        $lines = collect($r2['lines']);
        $this->assertSame(['800.00', '500.00', '500.00', '200.00', '0.00'], $lines->pluck('paid_amount')->all());

        // the earlier receipt is closed: balance 0, pointing at the new receipt; its own rows are unchanged (D32)
        $again = $this->api('GET', $host, "fees/receipt/{$r1['id']}?format=json", $admin)->assertOk()->json('data');
        $this->assertSame(['0.00', '800.00', $r2['receipt_no']], [$again['balance'], $again['balance_left'], $again['carried_to']]);
        $this->assertSame(['500.00', 'partial'], Tenancy::as($i, fn () => [(string) FeePayment::where('receipt_no', $r1['receipt_no'])->value('paid_amount'), FeePayment::where('receipt_no', $r1['receipt_no'])->value('status')]));
        $this->assertSame(1, Tenancy::as($i, fn () => FeeReceiptCarry::count()));
        $this->assertSame('750.00', \App\Support\Money::format($dues()->sum(fn ($d) => \App\Support\Money::toPaisa($d['amount']))));
    }

    public function test_a_due_fully_discounted_is_settled_and_a_discount_needs_the_right(): void
    {
        [$i, $admin, $host, $session, , , $student] = $this->setUpSchool();
        $key = collect($this->api('GET', $host, "fees/dues?student_id={$student->id}", $admin)->json('data.lines'))->firstWhere('fee_category_id', $session->id)['key'];
        $teacher = $this->makeUser($i, 'teacher');
        $this->api('POST', $host, 'fees/collect', $teacher, ['student_id' => $student->id, 'payment_method' => 'cash', 'keys' => [$key], 'paid' => '0', 'discount' => '1500'])->assertForbidden();
        $r = $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $student->id, 'payment_method' => 'cash', 'keys' => [$key], 'paid' => '0', 'discount' => '1500'])->assertCreated()->json('data');
        $this->assertSame(['0.00', '0.00', 'waived'], [$r['total'], $r['balance'], $r['lines'][0]['status']]);
        $this->assertNull(collect($this->api('GET', $host, "fees/dues?student_id={$student->id}", $admin)->json('data.lines'))->firstWhere('fee_category_id', $session->id));

        // the old per-line request still works (other screens use it)
        $line = collect($this->api('GET', $host, "fees/dues?student_id={$student->id}", $admin)->json('data.lines'))->first();
        $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $student->id, 'payment_method' => 'cash', 'lines' => [['key' => $line['key']]]])->assertCreated();
        $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $student->id, 'payment_method' => 'cash', 'lines' => [['key' => $line['key']]], 'keys' => [$line['key']], 'paid' => '1'])->assertStatus(422);
    }

    public function test_another_institution_cannot_see_or_carry(): void
    {
        [$i, $admin, $host, $session, , , $student] = $this->setUpSchool();
        $other = $this->makeInstitution('fee2other', 'school');
        $this->api('POST', $this->hostOf($other), 'fees/collect', $this->makeUser($other, 'admin'), ['student_id' => $student->id, 'payment_method' => 'cash', 'keys' => ['1:1:once'], 'paid' => '1'])->assertStatus(422);
        $this->assertSame(0, Tenancy::as($i, fn () => FeePayment::count()));
    }
}
