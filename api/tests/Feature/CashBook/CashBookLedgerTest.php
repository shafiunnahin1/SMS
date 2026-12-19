<?php

namespace Tests\Feature\CashBook;

use App\Models\{Enrollment, Expense, FeePayment};
use App\Support\Tenancy;

// D356 CASH.1: GET /cashbook/ledger - income and expense registers of a date range after the owner sample
class CashBookLedgerTest extends CashBookTestCase
{
    public function test_register_rows_day_totals_running_totals_and_previous_balances_on_every_method(): void
    {
        [$i, $admin] = $this->tenant(); $host = $this->hostOf($i);
        $s = $this->studentWithDues($i);
        $pay = fn (string $amount, string $method, string $date) => Tenancy::as($i, function () use ($s, $amount, $method, $date) {
            $e = Enrollment::where('student_id', $s->id)->first();
            return FeePayment::create(['student_id' => $s->id, 'enrollment_id' => $e->id, 'fee_category_id' => \App\Models\FeeCategory::first()->id,
                'amount' => $amount, 'paid_amount' => $amount, 'receipt_no' => 'LG-' . (FeePayment::count() + 1), 'payment_method' => $method, 'paid_at' => $date . ' 10:00:00']);
        });
        Tenancy::as($i, fn () => Enrollment::where('student_id', $s->id)->first()->update(['roll_no' => '35']));
        $pay('100.00', 'cash', '2026-10-12');                  // before the range: previous income
        $pay('500.00', 'cash', '2026-10-13');
        $pay('1500.50', 'bkash', '2026-10-13');               // every method counts (D356 (3))
        $pay('1200.00', 'bank', '2026-10-14');
        $pay('-5.00', 'cash', '2026-10-14');                   // a negative line that is not a cancelled receipt is not income
        Tenancy::as($i, function () {
            foreach ([['70.00', '2026-10-11', 'office', 'Paper'], ['12000.00', '2026-10-13', 'salary', 'Bipul, January'], ['500.00', '2026-10-13', 'internet', 'January'],
                ['9500.00', '2026-10-14', 'salary', 'Nahin, January']] as [$amount, $date, $category, $title]) {
                Expense::factory()->create(['amount' => $amount, 'expense_date' => $date, 'category' => $category, 'title' => $title, 'payment_method' => 'bank']);
            }
        });
        $data = $this->api('GET', $host, 'cashbook/ledger?from=2026-10-13&to=2026-10-14', $admin)->assertOk()->json('data');

        $this->assertSame('100.00', $data['income']['previous']);
        $this->assertSame(['2026-10-13', '2026-10-14'], array_column($data['income']['days'], 'date'));
        $this->assertSame(['2000.50', '1200.00'], array_column($data['income']['days'], 'total'));
        $this->assertSame(['2100.50', '3300.50'], array_column($data['income']['days'], 'running'));
        $row = $data['income']['days'][0]['rows'][0];
        $this->assertSame(['fee', 'Tuition', '500.00'], [$row['kind'], $row['head'], $row['amount']]);
        $this->assertSame(['Course', 'Batch', '35'], [$row['student']['class'], $row['student']['section'], $row['student']['roll']]);

        $this->assertSame('70.00', $data['expense']['previous']);
        $this->assertSame(['12500.00', '9500.00'], array_column($data['expense']['days'], 'total'));
        $this->assertSame('22070.00', $data['expense']['closing']);
        $this->assertSame(['expense', 'salary', 'Bipul, January'], [$data['expense']['days'][0]['rows'][0]['kind'], $data['expense']['days'][0]['rows'][0]['head'], $data['expense']['days'][0]['rows'][0]['title']]);

        // the heads for the filter; a chosen head narrows both the rows and the previous balance
        $this->assertContains('expense:salary', array_column($data['heads']['expense'], 'key'));
        $only = $this->api('GET', $host, 'cashbook/ledger?from=2026-10-13&to=2026-10-14&heads[]=expense:salary', $admin)->assertOk()->json('data');
        $this->assertSame(['0.00', []], [$only['income']['previous'], $only['income']['days']]);
        $this->assertSame(['0.00', '21500.00'], [$only['expense']['previous'], $only['expense']['closing']]);
    }

    public function test_first_load_is_today_and_bad_ranges_are_refused(): void
    {
        [$i, $admin] = $this->tenant(); $host = $this->hostOf($i);
        $this->api('GET', $host, 'cashbook/ledger', $admin)->assertOk()->assertJsonPath('data.from', '2026-10-15')->assertJsonPath('data.to', '2026-10-15');
        $this->api('GET', $host, 'cashbook/ledger?from=2026-10-14&to=2026-10-13', $admin)->assertUnprocessable();
        $this->api('GET', $host, 'cashbook/ledger?from=2026-10-14&to=2026-10-16', $admin)->assertUnprocessable();   // the future
        $this->api('GET', $host, 'cashbook/ledger?from=2024-01-01&to=2026-10-14', $admin)->assertUnprocessable();   // more than a year
        $this->api('GET', $host, 'cashbook/ledger', $this->makeUser($i, 'teacher'))->assertForbidden();
    }
}
