<?php

namespace Tests\Feature\Fees;

use App\Models\{CashBookClosing, FeeCategory, FeePayment};
use App\Services\CashBookService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D325 RCT.4: the counter takes a payment date (default today; a past day for a receipt written offline; never a future or closed day,
// 422); the receipt and cash book use it. The next due date only when a balance is left, after the payment date. Synthetic data only.
class PaymentDateTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_back_dated_payment_and_next_due_date(): void
    {
        Queue::fake();
        $this->travelTo('2026-10-20 10:00:00');
        $s = $this->school('rctdate');
        $h = $s['host'];
        Tenancy::as($s['i'], function () use ($s) {
            FeeCategory::create(['name' => 'Fixture fee A', 'amount' => 300, 'frequency' => 'once']);
            FeeCategory::create(['name' => 'Fixture fee B', 'amount' => 200, 'frequency' => 'once']);
            CashBookClosing::create(['date' => '2026-10-15', 'revision' => 1, 'status' => 'closed', 'opening_cash' => '0.00', 'cash_in' => '0.00', 'cash_out' => '0.00',
                'expected_closing' => '0.00', 'counted_cash' => '0.00', 'difference' => '0.00', 'closed_by' => $s['admin']->id]);
        });
        $keys = fn () => array_column($this->api('GET', $h, "fees/dues?student_id={$s['mine']->id}", $s['admin'])->json('data.lines'), 'key');
        $pay = fn (array $extra) => $this->api('POST', $h, 'fees/collect', $s['admin'], ['student_id' => $s['mine']->id, 'payment_method' => 'cash',
            'keys' => [$keys()[0]], 'paid' => '100'] + $extra);

        $pay(['paid_on' => '2026-10-21'])->assertStatus(422)->assertJsonValidationErrors('paid_on');   // future
        $pay(['paid_on' => '2026-10-15'])->assertStatus(422)->assertJsonValidationErrors('paid_on');   // closed day
        $pay(['paid_on' => '2026-10-18', 'next_due_date' => '2026-10-18'])->assertStatus(422)->assertJsonValidationErrors('next_due_date');   // not after the payment

        $r = $pay(['paid_on' => '2026-10-18', 'next_due_date' => '2026-11-05'])->assertCreated()->json('data');
        $this->assertStringStartsWith('2026-10-18', $r['paid_at']);
        $this->assertSame('2026-11-05', $r['next_due_date']);
        Tenancy::as($s['i'], function () use ($r) {
            $this->assertSame(['2026-11-05'], FeePayment::where('receipt_no', $r['receipt_no'])->get()->map(fn ($p) => \Illuminate\Support\Carbon::parse($p->next_due_date)->toDateString())->unique()->values()->all());
            $this->assertSame('100.00', app(CashBookService::class)->show('2026-10-18')['cash_in']);
            $this->assertSame('0.00', app(CashBookService::class)->show('2026-10-20')['cash_in']);
        });

        // nothing left: no next due date is stored even when sent; today by default
        $k = $keys();
        $full = $this->api('POST', $h, 'fees/collect', $s['admin'], ['student_id' => $s['mine']->id, 'payment_method' => 'cash', 'keys' => $k,
            'paid' => '400', 'next_due_date' => '2026-12-01'])->assertCreated()->json('data');
        $this->assertNull($full['next_due_date']);
        $this->assertStringStartsWith('2026-10-20', $full['paid_at']);
    }
}
