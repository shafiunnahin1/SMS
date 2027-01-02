<?php

namespace App\Services;

use App\Models\{CashBookPeriod, Donation, DonationFund, Donor, Expense, FeeCategory, FeePayment, InventoryMovement};
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Collection;

// D356 CASH.1: the cash book as an income and expense register (owner sample). Every payment method counts (D356 (3)); the sources are
// the ones the day figures use (D82, D325 RCT.3, R3.9 store, R3.11 donations). Each side starts with its own previous balance: the
// total of that side from the first entry up to the day before `from` (D356 (2)). Rows are only read (D32); nothing is stored.
// The page composes the description from the returned parts in the chosen language (D356 (9)).
class CashBookLedger
{
    /** income heads: fee:{category id}, donation, store; expense heads: expense:{category}, cancelled, store_return, donation_reversal */
    public function heads(): array
    {
        $income = FeeCategory::orderBy('name')->get(['id', 'name'])->map(fn ($c) => ['key' => 'fee:' . $c->id, 'name' => $c->name, 'kind' => 'fee'])
            ->push(['key' => 'donation', 'name' => null, 'kind' => 'donation'])->push(['key' => 'store', 'name' => null, 'kind' => 'store'])
            ->push(['key' => 'settlement_in', 'name' => null, 'kind' => 'settlement_in']);
        $expense = Expense::query()->distinct()->orderBy('category')->pluck('category')->map(fn ($c) => ['key' => 'expense:' . $c, 'name' => $c, 'kind' => 'expense'])
            ->push(['key' => 'cancelled', 'name' => null, 'kind' => 'cancelled'])->push(['key' => 'store_return', 'name' => null, 'kind' => 'store_return'])
            ->push(['key' => 'donation_reversal', 'name' => null, 'kind' => 'donation_reversal'])
            ->push(['key' => 'settlement_out', 'name' => null, 'kind' => 'settlement_out']);
        return ['income' => $income->values()->all(), 'expense' => $expense->values()->all()];
    }

    public function build(string $from, string $to, ?array $heads = null): array
    {
        $start = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->startOfDay()->addDay();
        $want = fn (string $key) => $heads === null || in_array($key, $heads, true);
        $feeIds = fn () => $heads === null ? null : collect($heads)->filter(fn ($h) => str_starts_with($h, 'fee:'))->map(fn ($h) => (int) substr($h, 4))->values()->all();
        $categories = fn () => $heads === null ? null : collect($heads)->filter(fn ($h) => str_starts_with($h, 'expense:'))->map(fn ($h) => substr($h, 8))->values()->all();

        // D357 (4): the previous balance counts only from the start of the open period (the day after the last close before `from`)
        $closes = CashBookPeriod::active()->orderBy('closed_on')->get();
        $floorClose = $closes->filter(fn ($c) => $c->closed_on->format('Y-m-d') < $from)->last();
        $floorDate = $floorClose ? $floorClose->closed_on->copy()->addDay()->format('Y-m-d') : '1000-01-01';
        $floor = Carbon::parse($floorDate)->startOfDay();
        $income = collect(); $expense = collect(); $prevIn = 0; $prevOut = 0;
        $fees = FeePayment::query()->where('paid_amount', '>', 0)->when($feeIds() !== null, fn ($q) => $q->whereIn('fee_category_id', $feeIds()));
        $cancelled = FeePayment::query()->where('paid_amount', '<', 0)->where('receipt_no', 'like', FeeReceiptCancelService::PREFIX . '%');
        if ($heads === null || $feeIds()) {
            $prevIn += $this->paisa((clone $fees)->where('paid_at', '>=', $floor)->where('paid_at', '<', $start)->sum('paid_amount'));
            $rows = (clone $fees)->where('paid_at', '>=', $start)->where('paid_at', '<', $end)
                ->with(['feeCategory:id,name', 'student', 'enrollment.program:id,name', 'enrollment.batch.group'])->orderBy('paid_at')->orderBy('id')->get();
            foreach ($rows as $p) $income->push($this->feeRow($p, 'fee', (string) $p->paid_amount));
        }
        if ($want('cancelled')) {
            $prevOut -= $this->paisa((clone $cancelled)->where('paid_at', '>=', $floor)->where('paid_at', '<', $start)->sum('paid_amount'));
            $rows = (clone $cancelled)->where('paid_at', '>=', $start)->where('paid_at', '<', $end)
                ->with(['feeCategory:id,name', 'student', 'enrollment.program:id,name', 'enrollment.batch.group'])->orderBy('paid_at')->orderBy('id')->get();
            foreach ($rows as $p) $expense->push($this->feeRow($p, 'cancelled', Money::format(-Money::toPaisa((string) $p->paid_amount))));
        }

        $donations = fn (string $status) => Donation::query()->where('status', $status);
        foreach (['donation' => ['received', $income], 'donation_reversal' => ['reversed', $expense]] as $key => [$status, $side]) {
            if (!$want($key)) continue;
            $before = $this->paisa($donations($status)->where('received_on', '>=', $floorDate)->where('received_on', '<', $from)->sum('amount'));
            $key === 'donation' ? $prevIn += $before : $prevOut += $before;
            $rows = $donations($status)->where('received_on', '>=', $from)->where('received_on', '<=', $to)->orderBy('received_on')->orderBy('id')->get();
            $funds = DonationFund::whereIn('id', $rows->pluck('fund_id')->unique())->pluck('name', 'id');
            $donors = Donor::whereIn('id', $rows->pluck('donor_id')->filter()->unique())->pluck('name', 'id');
            foreach ($rows as $d) $side->push(['date' => $d->received_on->format('Y-m-d'), 'kind' => $key, 'head' => $funds[$d->fund_id] ?? null,
                'donor' => $d->donor_id ? ($donors[$d->donor_id] ?? null) : null, 'ref' => $d->receipt_no, 'amount' => (string) $d->amount]);
        }

        $store = fn (string $type) => InventoryMovement::query()->where('type', $type)->whereNotNull('payment_method');
        foreach (['store' => ['sale', $income], 'store_return' => ['return', $expense]] as $key => [$type, $side]) {
            if (!$want($key)) continue;
            $before = $this->paisa($store($type)->where('created_at', '>=', $floor)->where('created_at', '<', $start)->sum('total_amount'));
            $key === 'store' ? $prevIn += $before : $prevOut += $before;
            foreach ($store($type)->where('created_at', '>=', $start)->where('created_at', '<', $end)->with('item:id,name')->orderBy('created_at')->orderBy('id')->get() as $m) {
                $side->push(['date' => $m->created_at->format('Y-m-d'), 'kind' => $key, 'head' => $m->item?->name, 'ref' => $m->receipt_no, 'amount' => (string) $m->total_amount]);
            }
        }

        if ($heads === null || $categories()) {
            $expenses = Expense::query()->when($categories() !== null, fn ($q) => $q->whereIn('category', $categories()));
            $prevOut += $this->paisa((clone $expenses)->where('expense_date', '>=', $floorDate)->where('expense_date', '<', $from)->sum('amount'));
            foreach ((clone $expenses)->where('expense_date', '>=', $from)->where('expense_date', '<=', $to)->orderBy('expense_date')->orderBy('id')->get() as $e) {
                $expense->push(['date' => Carbon::parse($e->expense_date)->format('Y-m-d'), 'kind' => 'expense', 'head' => $e->category, 'title' => $e->title,
                    'ref' => (string) $e->id, 'amount' => (string) $e->amount]);
            }
        }

        // D357 (2): each close in the range adds its settlement row; the totals start again after the close date
        $inRange = $closes->filter(fn ($c) => ($d = $c->closed_on->format('Y-m-d')) >= $from && $d <= $to);
        foreach ($inRange as $c) {
            if ($c->direction === 'none') continue;
            [$key, $side] = $c->direction === 'deposit' ? ['settlement_out', $expense] : ['settlement_in', $income];
            if (!$want($key)) continue;
            $side->push(['date' => $c->closed_on->format('Y-m-d'), 'kind' => $key, 'source' => $c->source, 'head' => $c->account_name,
                'ref' => (string) $c->id, 'amount' => (string) $c->settlement, 'settlement' => true]);
        }
        $resets = $inRange->map(fn ($c) => $c->closed_on->format('Y-m-d'))->values()->all();
        return ['from' => $from, 'to' => $to, 'closes' => $resets, 'income' => $this->side($income, $prevIn, $resets), 'expense' => $this->side($expense, $prevOut, $resets)];
    }

    private function paisa(mixed $sum): int
    {
        return Money::toPaisa($sum === null ? '0' : (string) $sum);
    }

    private function feeRow(FeePayment $p, string $kind, string $amount): array
    {
        $e = $p->enrollment;
        return ['date' => $p->paid_at->format('Y-m-d'), 'kind' => $kind, 'head' => $p->feeCategory?->name, 'ref' => $p->receipt_no, 'amount' => $amount,
            'student' => ['name' => $p->student?->name, 'class' => $e?->program?->name, 'section' => $e?->batch?->name, 'place' => \App\Support\SectionName::applies() ? \App\Support\SectionName::title($e?->batch) : null,
                'group' => $e?->batch?->group?->name, 'roll' => $e?->roll_no === null ? null : (string) $e->roll_no]];
    }

    /** rows grouped by date (stable order), each day's total and the running total after it */
    private function side(Collection $rows, int $previous, array $resets = []): array
    {
        $running = $previous; $days = []; $sum = 0; sort($resets); $next = 0;
        foreach ($rows->sortBy('date', SORT_STRING)->groupBy('date') as $date => $list) {
            // D357: a close before this day (even one with no row on this side) starts the next period at zero
            while ($next < count($resets) && $resets[$next] < $date) { $running = 0; $next++; }
            $total = $list->sum(fn ($r) => Money::toPaisa($r['amount']));
            $running += $total; $sum += $total;
            $days[] = ['date' => $date, 'rows' => $list->values()->all(), 'total' => Money::format($total), 'running' => Money::format($running)];
        }
        if ($next < count($resets)) $running = 0;
        return ['previous' => Money::format($previous), 'days' => $days, 'total' => Money::format($sum), 'closing' => Money::format($running)];
    }
}
