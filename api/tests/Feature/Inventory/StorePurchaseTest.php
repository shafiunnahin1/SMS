<?php

namespace Tests\Feature\Inventory;

use App\Models\{Expense, InventoryItem};
use App\Services\Accounting\{AccountingPostingService, AccountingService};
use App\Services\ExpenseService;
use App\Support\{Money, Tenancy};

// a store purchase that is paid when the goods come in is an expense of that day (inventory.md §4, D32)
class StorePurchaseTest extends InventoryTestCase
{
    public function test_a_paid_receipt_is_one_expense_and_an_unpaid_one_is_none(): void
    {
        [$i, $admin] = $this->tenant(); $host = $this->hostOf($i); $id = $this->item($i, $admin);
        $this->move($i, $admin, 'receive', ['item_id' => $id, 'qty' => '10', 'unit_amount' => '50'])->assertCreated();
        $this->move($i, $admin, 'receive', ['item_id' => $id, 'qty' => '10', 'unit_amount' => '0', 'payment_method' => 'cash'])->assertCreated();   // a gift costs nothing
        $this->assertSame(0, Tenancy::as($i, fn () => Expense::count()));
        $this->move($i, $admin, 'receive', ['item_id' => $id, 'qty' => '3', 'unit_amount' => '20.50', 'payment_method' => 'cash', 'supplier' => 'Shop A', 'reference' => 'B-9'])
            ->assertCreated()->assertJsonPath('data.payment_method', 'cash');
        $e = Tenancy::as($i, fn () => Expense::sole());
        $this->assertSame([ExpenseService::STORE_CATEGORY, '61.50', '2026-10-15', 'cash', 'manual', $admin->id],
            [$e->category, (string) $e->amount, $e->expense_date->toDateString(), $e->payment_method, $e->source, $e->added_by]);
        $this->assertStringContainsString('Shop A · B-9', $e->note);
        $ledger = $this->api('GET', $host, 'cashbook/ledger?from=2026-10-15&to=2026-10-15', $admin)->assertOk()->getContent();
        $this->assertStringContainsString('61.50', $ledger);
        // a mistake is cancelled as any expense; the stock is not touched
        $this->api('DELETE', $host, "expenses/{$e->id}", $admin)->assertOk();
        $this->assertSame(['0.00', '23.00'], Tenancy::as($i, fn () => [Money::format(Money::toPaisa((string) Expense::sum('amount'))), InventoryItem::findOrFail($id)->stock]));
    }

    public function test_a_refused_expense_leaves_no_goods(): void
    {
        [$i, $admin] = $this->tenant(); $id = $this->item($i, $admin);
        $this->move($i, $admin, 'receive', ['item_id' => $id, 'qty' => '10', 'unit_amount' => '99999999', 'payment_method' => 'cash'])->assertStatus(422);
        $this->assertSame('0.00', Tenancy::as($i, fn () => InventoryItem::findOrFail($id)->stock));
    }

    public function test_it_is_posted_to_the_stock_account(): void
    {
        [$i, $admin] = $this->tenant();
        $i->forceFill(['settings' => array_replace($i->settings ?? [], ['accounting' => ['start_date' => '2026-10-01']])])->save();
        $id = $this->item($i, $admin);
        $this->move($i, $admin, 'receive', ['item_id' => $id, 'qty' => '2', 'unit_amount' => '30', 'payment_method' => 'cash'])->assertCreated();
        Tenancy::as($i->fresh(), function () {
            app(AccountingService::class)->ensureChart();
            $e = Expense::sole();
            app(AccountingPostingService::class)->post('expense', $e->id);
            $v = \App\Models\Voucher::where('source', 'expense')->where('source_id', $e->id)->with('lines')->sole();
            $codes = \App\Models\LedgerAccount::pluck('code', 'id');
            $this->assertSame([['1100', '0.00', '60.00'], ['1500', '60.00', '0.00']],
                $v->lines->map(fn ($l) => [$codes[$l->account_id], $l->debit, $l->credit])->sortBy(fn ($r) => $r[0])->values()->all());
        });
    }
}
