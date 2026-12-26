<?php

namespace Tests\Feature\CashBook;

use App\Models\{CashBookPeriod, Expense, Voucher};
use App\Support\Tenancy;

// D357 CASHC.1: closing the cash book period brings the cash to zero, posts the voucher and starts the next period at zero
class CashBookPeriodTest extends CashBookTestCase
{
    private function spend($i, string $amount, string $date): void
    {
        Tenancy::as($i, fn () => Expense::factory()->create(['amount' => $amount, 'expense_date' => $date, 'category' => 'office', 'title' => 'Paper', 'payment_method' => 'cash']));
    }

    public function test_surplus_is_deposited_into_a_bank_with_a_contra_voucher_and_the_next_period_starts_at_zero(): void
    {
        [$i, $admin] = $this->tenant(); $host = $this->hostOf($i);
        $i->forceFill(['settings' => array_replace_recursive($i->settings ?? [], ['accounting' => ['start_date' => '2026-10-01']])])->save();
        $this->fee($i, '1000.00', 'cash', '2026-10-12');
        $this->spend($i, '300.00', '2026-10-12');
        $this->fee($i, '50.00', 'cash', '2026-10-14');          // after the close: the next period

        $state = $this->api('GET', $host, 'cashbook/periods?date=2026-10-12', $admin)->assertOk()->json('data');
        $this->assertSame(['1000.00', '300.00', '700.00', 'deposit'], [$state['preview']['income_total'], $state['preview']['expense_total'], $state['preview']['settlement'], $state['preview']['direction']]);
        $this->assertContains('1200', array_column($state['accounts']['bank'], 'code'));

        $this->api('POST', $host, 'cashbook/periods', $admin, ['date' => '2026-10-12', 'source' => 'other', 'account_code' => '3100'])->assertUnprocessable();   // a surplus goes to a bank
        $id = $this->api('POST', $host, 'cashbook/periods', $admin, ['date' => '2026-10-12', 'source' => 'bank', 'account_code' => '1200', 'note' => 'year end'])
            ->assertCreated()->json('data.id');

        $voucher = Tenancy::as($i, fn () => Voucher::with('lines.account')->where('source', 'cashbook')->where('source_id', $id)->first());
        $this->assertSame(['contra', 'posted'], [$voucher->type, $voucher->status]);
        $lines = $voucher->lines->mapWithKeys(fn ($l) => [$l->account->code => [(string) $l->debit, (string) $l->credit]])->all();
        ksort($lines); $this->assertSame(['1100' => ['0.00', '700.00'], '1200' => ['700.00', '0.00']], $lines);

        // the close day: the deposit row on the expense side makes both sides equal; the next period's previous balance is zero
        $day = $this->api('GET', $host, 'cashbook/ledger?from=2026-10-12&to=2026-10-12', $admin)->assertOk()->json('data');
        $this->assertSame(['settlement_out', '700.00'], [$day['expense']['days'][0]['rows'][1]['kind'], $day['expense']['days'][0]['rows'][1]['amount']]);
        $this->assertSame([$day['income']['days'][0]['running'], '1000.00'], [$day['expense']['days'][0]['running'], '1000.00']);
        $next = $this->api('GET', $host, 'cashbook/ledger?from=2026-10-13&to=2026-10-14', $admin)->assertOk()->json('data');
        $this->assertSame(['0.00', '0.00', '50.00'], [$next['income']['previous'], $next['expense']['previous'], $next['income']['closing']]);
        $across = $this->api('GET', $host, 'cashbook/ledger?from=2026-10-12&to=2026-10-14', $admin)->assertOk()->json('data');
        $this->assertSame(['50.00', '0.00'], [$across['income']['closing'], $across['expense']['closing']]);   // the totals restart after the close

        // a close on or before the last one is refused
        $this->api('POST', $host, 'cashbook/periods', $admin, ['date' => '2026-10-11'])->assertUnprocessable();

        // undo: a reopen row, the voucher reversed, the close row kept (D32)
        $this->api('POST', $host, "cashbook/periods/{$id}/reopen", $admin, ['reason' => 'wrong date'])->assertCreated();
        Tenancy::as($i, function () use ($id) {
            $this->assertSame(2, CashBookPeriod::count());
            $this->assertNull(CashBookPeriod::active()->first());
            $this->assertTrue(Voucher::where('reverses_id', Voucher::where('source', 'cashbook')->where('source_id', $id)->value('id'))->exists());
            $this->expectException(\App\Exceptions\BusinessException::class);
            CashBookPeriod::find($id)->delete();
        });
    }

    public function test_the_accountant_closes_and_undoes_a_period_too(): void   // D358
    {
        [$i, $admin] = $this->tenant(); $host = $this->hostOf($i);
        $accountant = $this->makeUser($i, 'accountant');
        $this->fee($i, '400.00', 'cash', '2026-10-13');
        $id = $this->api('POST', $host, 'cashbook/periods', $accountant, ['date' => '2026-10-13', 'source' => 'bank', 'account_name' => 'Sonali Bank'])
            ->assertCreated()->json('data.id');
        $this->api('POST', $host, "cashbook/periods/{$id}/reopen", $accountant, ['reason' => 'wrong bank'])->assertCreated();
        $this->api('POST', $host, "cashbook/periods/{$id}/reopen", $accountant, ['reason' => 'again'])->assertStatus(422);   // already undone
    }

    public function test_shortfall_is_brought_in_from_another_source_without_accounting(): void
    {
        [$i, $admin] = $this->tenant(); $host = $this->hostOf($i);
        $this->fee($i, '100.00', 'cash', '2026-10-13');
        $this->spend($i, '250.00', '2026-10-13');
        $preview = $this->api('GET', $host, 'cashbook/periods?date=2026-10-13', $admin)->assertOk()->json('data.preview');
        $this->assertSame(['150.00', 'withdraw'], [$preview['settlement'], $preview['direction']]);
        $this->api('POST', $host, 'cashbook/periods', $admin, ['date' => '2026-10-13', 'source' => 'other'])->assertUnprocessable();   // name the source
        $this->api('POST', $host, 'cashbook/periods', $admin, ['date' => '2026-10-13', 'source' => 'other', 'account_name' => 'Owner'])->assertCreated()
            ->assertJsonPath('data.voucher_id', null);
        $day = $this->api('GET', $host, 'cashbook/ledger?from=2026-10-13&to=2026-10-13', $admin)->assertOk()->json('data');
        $in = collect($day['income']['days'][0]['rows'])->firstWhere('kind', 'settlement_in');
        $this->assertSame(['Owner', '150.00', 'other'], [$in['head'], $in['amount'], $in['source']]);
        $this->assertSame($day['income']['days'][0]['running'], $day['expense']['days'][0]['running']);
        $this->api('GET', $host, 'cashbook/periods?date=2026-10-16', $admin)->assertUnprocessable();   // the future
    }
}
