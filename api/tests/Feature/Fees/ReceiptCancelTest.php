<?php

namespace Tests\Feature\Fees;

use App\Models\{FeeCategory, FeePayment, FeeReceiptCarry};
use App\Services\CashBookService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D325 RCT.3: cancel = reversing lines (the original rows never change, D32); the money returns to the dues and leaves the cash book
// on the cancelling day; correct = cancel + a new receipt linked once; refused (409): already cancelled, refunded, balance carried to a
// fully paid receipt; a view grant cannot cancel (403), an edit grant can; the other institution is untouched. Synthetic data only.
class ReceiptCancelTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    private function pay(array $s, int $studentId, ?string $corrects = null)
    {
        $keys = array_column($this->api('GET', $s['host'], "fees/dues?student_id={$studentId}", $s['admin'])->json('data.lines'), 'key');
        return $this->api('POST', $s['host'], 'fees/collect', $s['admin'], ['student_id' => $studentId, 'payment_method' => 'cash',
            'lines' => [['key' => $keys[0]]]] + ($corrects ? ['corrects' => $corrects] : []));
    }

    private function panel(array $s, $user, string $method, string $path, array $data = [])
    {
        $this->app['auth']->forgetGuards();
        return $this->json($method, "http://{$s['host']}/api/v1/{$path}", $data, ['Authorization' => 'Bearer ' . $user->createToken('t')->plainTextToken, 'X-Admin-Panel' => '1']);
    }

    public function test_cancel_returns_the_dues_and_correct_links_a_new_receipt(): void
    {
        Queue::fake();
        $this->travelTo('2026-10-20 10:00:00');
        $s = $this->school('rctcxl');
        $o = $this->school('rctcxl2');
        Tenancy::as($s['i'], fn () => FeeCategory::create(['name' => 'Fixture fee', 'amount' => 300, 'frequency' => 'once']));
        Tenancy::as($o['i'], fn () => FeeCategory::create(['name' => 'Fixture fee', 'amount' => 300, 'frequency' => 'once']));
        $student = $s['mine']->id;
        $r = $this->pay($s, $student)->assertCreated()->json('data');
        $this->pay($o, $o['mine']->id)->assertCreated();
        $before = Tenancy::as($s['i'], fn () => FeePayment::where('receipt_no', $r['receipt_no'])->get()->toArray());
        $dues = fn () => count($this->api('GET', $s['host'], "fees/dues?student_id={$student}", $s['admin'])->json('data.lines'));
        $duesBefore = $dues();

        $this->api('POST', $s['host'], 'fees/receipts/cancel', $s['admin'], ['receipt_no' => $r['receipt_no']])->assertStatus(422);   // a reason is required
        $c = $this->api('POST', $s['host'], 'fees/receipts/cancel', $s['admin'], ['receipt_no' => $r['receipt_no'], 'reason' => 'Wrong student'])->assertOk()->json('data');
        $this->assertSame('Wrong student', $c['cancellation']['reason']);
        $this->assertNull($c['cancellation']['new_receipt_no']);
        $this->assertSame($before, Tenancy::as($s['i'], fn () => FeePayment::where('receipt_no', $r['receipt_no'])->get()->toArray()), 'the original rows never change');
        $this->assertSame($duesBefore + 1, $dues(), 'the money returns to the dues');
        $day = Tenancy::as($s['i'], fn () => app(CashBookService::class)->show('2026-10-20'));
        $this->assertSame(['300.00', '300.00', '300.00'], [$day['cash_in'], $day['cash_out'], $day['cancelled_receipts']], 'in when paid, out when cancelled');
        $row = collect($this->api('GET', $s['host'], 'fees/payments?q=' . $r['receipt_no'], $s['admin'])->json('data'))->firstWhere('receipt_no', $r['receipt_no']);
        $this->assertTrue($row['cancelled']);

        // already cancelled; an unknown receipt is 404 (receipt numbers are per institution)
        $this->api('POST', $s['host'], 'fees/receipts/cancel', $s['admin'], ['receipt_no' => $r['receipt_no'], 'reason' => 'Again'])->assertStatus(409)->assertJsonPath('error', 'receipt_already_cancelled');
        $this->api('POST', $s['host'], 'fees/receipts/cancel', $s['admin'], ['receipt_no' => 'NO-SUCH-1', 'reason' => 'Fixture'])->assertNotFound();

        // correct: a new receipt names the cancelled one; linked once
        $n = $this->pay($s, $student, $r['receipt_no'])->assertCreated()->json('data');
        $this->assertSame($r['receipt_no'], $n['corrects']);
        $this->assertSame($n['receipt_no'], $this->api('GET', $s['host'], "fees/receipt/{$r['id']}?format=json", $s['admin'])->json('data.cancellation.new_receipt_no'));
        $this->pay($s, $s['sister']->id, $r['receipt_no'])->assertStatus(422);   // another student's, and already corrected

        // the other institution: its own receipt and no cancellation
        Tenancy::as($o['i'], fn () => $this->assertSame(0, \App\Models\FeeReceiptCancellation::count()));
    }

    public function test_refused_cases_and_grants(): void
    {
        Queue::fake();
        $s = $this->school('rctref');
        Tenancy::as($s['i'], function () {
            FeeCategory::create(['name' => 'Fixture fee A', 'amount' => 300, 'frequency' => 'once']);
            FeeCategory::create(['name' => 'Fixture fee B', 'amount' => 200, 'frequency' => 'once']);
        });
        $a = $this->pay($s, $s['mine']->id)->json('data');
        $b = $this->pay($s, $s['mine']->id)->json('data');
        $c = $this->pay($s, $s['other']->id)->json('data');

        // refunded: a reversing line points at the receipt
        Tenancy::as($s['i'], function () use ($a) {
            $l = FeePayment::where('receipt_no', $a['receipt_no'])->first();
            FeePayment::create($l->only(['student_id', 'enrollment_id', 'batch_id', 'fee_category_id', 'amount', 'discount', 'month', 'payment_method']) +
                ['paid_amount' => '-100.00', 'receipt_no' => 'RFD-2026-09999', 'line_no' => 1, 'paid_at' => now(), 'status' => 'reversed', 'reverses_id' => $l->id]);
        });
        $this->api('POST', $s['host'], 'fees/receipts/cancel', $s['admin'], ['receipt_no' => $a['receipt_no'], 'reason' => 'Fixture'])->assertStatus(409)->assertJsonPath('error', 'receipt_refunded');
        $this->api('POST', $s['host'], 'fees/receipts/cancel', $s['admin'], ['receipt_no' => 'RFD-2026-09999', 'reason' => 'Fixture'])->assertStatus(409);

        // carried to a fully paid receipt
        Tenancy::as($s['i'], fn () => FeeReceiptCarry::create(['student_id' => $s['mine']->id, 'from_receipt_no' => $b['receipt_no'], 'to_receipt_no' => $c['receipt_no'], 'amount' => '0.00']));
        $this->api('POST', $s['host'], 'fees/receipts/cancel', $s['admin'], ['receipt_no' => $b['receipt_no'], 'reason' => 'Fixture'])->assertStatus(409)->assertJsonPath('error', 'receipt_carried_paid');

        // grants: none / view = 403; edit = allowed
        $karim = $s['karimUser'];
        $this->panel($s, $karim, 'POST', 'fees/receipts/cancel', ['receipt_no' => $c['receipt_no'], 'reason' => 'Fixture'])->assertForbidden();
        $this->api('PUT', $s['host'], "admin/users/{$karim->id}/page-grants", $s['admin'], ['pages' => ['receipts'], 'access' => ['receipts' => 'view']])->assertOk();
        $this->panel($s, $karim, 'POST', 'fees/receipts/cancel', ['receipt_no' => $c['receipt_no'], 'reason' => 'Fixture'])->assertForbidden();
        $this->api('PUT', $s['host'], "admin/users/{$karim->id}/page-grants", $s['admin'], ['pages' => ['receipts'], 'access' => ['receipts' => 'edit']])->assertOk();
        $this->panel($s, $karim, 'POST', 'fees/receipts/cancel', ['receipt_no' => $c['receipt_no'], 'reason' => 'Fixture'])->assertOk();
        $this->api('POST', $s['host'], 'fees/receipts/cancel', $s['accountant'] ?? $karim, ['receipt_no' => $a['receipt_no'], 'reason' => 'Fixture'])->assertForbidden();
    }
}
