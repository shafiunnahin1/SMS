<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\{CashBookPeriod, LedgerAccount, User};
use App\Services\Accounting\{AccountingPostingService, AccountingService};
use App\Support\{Money, Tenancy};
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

// D357 CASHC.1: closing the cash book period. The cash of the period (income - expense of every method, D356) is settled to zero by one
// row on the close date: a surplus is deposited into a bank (expense side), a shortfall is brought in from a bank or another source (income
// side). With accounting on, the close posts one automatic voucher (source `cashbook`); otherwise it stays in the unposted list.
class CashBookPeriodService
{
    public function __construct(private CashBookLedger $ledger, private AccountingService $accounting, private AccountingPostingService $posting) {}

    /** the periods (newest first), where the open period starts, the accounts to pick and, for a date, what a close would settle */
    public function state(?string $date): array
    {
        $undone = CashBookPeriod::where('kind', 'reopen')->pluck('reverses_id')->all();
        $periods = CashBookPeriod::where('kind', 'close')->orderByDesc('closed_on')->orderByDesc('id')->get()->map(fn (CashBookPeriod $p) => [
            'id' => $p->id, 'period_start' => $p->period_start?->format('Y-m-d'), 'closed_on' => $p->closed_on->format('Y-m-d'),
            'income_total' => (string) $p->income_total, 'expense_total' => (string) $p->expense_total, 'settlement' => (string) $p->settlement,
            'direction' => $p->direction, 'source' => $p->source, 'account_name' => $p->account_name, 'voucher_id' => $p->voucher_id,
            'note' => $p->note, 'reopened' => in_array($p->id, $undone, true), 'created_at' => $p->created_at?->toIso8601String()]);
        $last = $this->lastClose();
        return ['periods' => $periods->values()->all(), 'open_from' => $last ? $last->closed_on->copy()->addDay()->format('Y-m-d') : null,
            'accounting' => (bool) $this->posting->enabled(), 'accounts' => $this->accounts(), 'preview' => $date ? $this->preview($date) : null];
    }

    public function preview(string $date): array
    {
        $last = $this->lastClose();
        if ($date > now()->toDateString()) $this->invalid('date', __('errors.cashbook_period_future'));
        if ($last && $date <= $last->closed_on->format('Y-m-d')) $this->invalid('date', __('errors.cashbook_period_order'));
        // the previous balance of the next day is exactly this period's total up to the close date (D357 (4))
        $next = Carbon::parse($date)->addDay()->format('Y-m-d');
        $book = $this->ledger->build($next, $next, null);
        $in = Money::toPaisa($book['income']['previous']); $out = Money::toPaisa($book['expense']['previous']); $cash = $in - $out;
        return ['period_start' => $last ? $last->closed_on->copy()->addDay()->format('Y-m-d') : null, 'closed_on' => $date,
            'income_total' => Money::format($in), 'expense_total' => Money::format($out), 'cash' => Money::format($cash),
            'settlement' => Money::format(abs($cash)), 'direction' => $cash > 0 ? 'deposit' : ($cash < 0 ? 'withdraw' : 'none')];
    }

    public function close(User $actor, array $data): CashBookPeriod
    {
        $period = DB::transaction(function () use ($actor, $data) {
            Tenancy::current()->newQuery()->whereKey(Tenancy::current()->id)->lockForUpdate()->firstOrFail();
            $p = $this->preview($data['date']);
            $source = $p['direction'] === 'none' ? 'none' : ($data['source'] ?? null);
            if ($p['direction'] !== 'none' && !in_array($source, ['bank', 'other'], true)) $this->invalid('source', __('errors.cashbook_period_source'));
            if ($p['direction'] === 'deposit' && $source !== 'bank') $this->invalid('source', __('errors.cashbook_period_source'));
            [$code, $name] = [null, null];
            if ($source !== 'none') {
                if ($this->posting->enabled()) {
                    $account = $this->pickable($source)->where('code', (string) ($data['account_code'] ?? ''))->first()
                        ?? $this->invalid('account_code', __('errors.cashbook_period_account'));
                    [$code, $name] = [$account->code, $account->name];
                } else {
                    $name = trim((string) ($data['account_name'] ?? ''));
                    if ($name === '') $this->invalid('account_name', __('errors.cashbook_period_account'));
                }
            }
            return CashBookPeriod::create(['kind' => 'close', 'period_start' => $p['period_start'], 'closed_on' => $p['closed_on'],
                'income_total' => $p['income_total'], 'expense_total' => $p['expense_total'], 'settlement' => $p['settlement'],
                'direction' => $p['direction'], 'source' => $source, 'account_code' => $code, 'account_name' => $name,
                'note' => isset($data['note']) && trim($data['note']) !== '' ? trim($data['note']) : null, 'created_by' => $actor->id]);
        });
        // a voucher that cannot post now (locked month, before the start date) stays in the unposted list (accounting.md §3)
        try { $voucher = $this->posting->post('cashbook', $period->id); } catch (BusinessException) { $voucher = null; }
        if ($voucher) { $period->voucher_id = $voucher->id; $period->save(); }
        return $period->refresh();
    }

    /** undo the latest close with a reason; its posted voucher is reversed (D357 (1)) */
    public function reopen(User $actor, int $id, string $reason): CashBookPeriod
    {
        return DB::transaction(function () use ($actor, $id, $reason) {
            Tenancy::current()->newQuery()->whereKey(Tenancy::current()->id)->lockForUpdate()->firstOrFail();
            $close = CashBookPeriod::where('kind', 'close')->findOrFail($id);
            $last = $this->lastClose();
            if (!$last || $last->id !== $close->id) throw new BusinessException(__('errors.cashbook_period_latest'), 'cashbook_period_latest', 422);
            $voucherId = $close->voucher_id ?? \App\Models\Voucher::where('source', 'cashbook')->where('source_id', $close->id)->value('id');
            if ($voucherId && \App\Models\Voucher::whereKey($voucherId)->value('status') === 'posted') $this->accounting->reverse($actor, (int) $voucherId, $reason);
            return CashBookPeriod::create(['kind' => 'reopen', 'reverses_id' => $close->id, 'period_start' => $close->period_start, 'closed_on' => $close->closed_on,
                'income_total' => (string) $close->income_total, 'expense_total' => (string) $close->expense_total, 'settlement' => (string) $close->settlement,
                'direction' => $close->direction, 'source' => $close->source, 'account_code' => $close->account_code, 'account_name' => $close->account_name,
                'note' => $reason, 'created_by' => $actor->id]);
        });
    }

    public function lastClose(): ?CashBookPeriod
    {
        return CashBookPeriod::active()->orderByDesc('closed_on')->orderByDesc('id')->first();
    }

    /** bank accounts (1200 and its sub-accounts) and other sources (owner capital, loans: equity and liability accounts) */
    private function accounts(): array
    {
        if (!$this->posting->enabled()) return ['bank' => [], 'other' => []];
        $this->accounting->ensureChart();
        $list = fn (string $s) => $this->pickable($s)->orderBy('code')->get(['code', 'name'])->map(fn ($a) => ['code' => $a->code, 'name' => $a->name])->all();
        return ['bank' => $list('bank'), 'other' => $list('other')];
    }

    private function pickable(string $source)
    {
        $q = LedgerAccount::query()->where('is_active', true);
        return $source === 'bank'
            ? $q->where(fn ($w) => $w->where('code', '1200')->orWhere('code', 'like', '1200.%'))
            : $q->whereIn('type', ['equity', 'liability'])->where('is_cash_or_bank', false);
    }

    private function invalid(string $field, string $message): never
    {
        throw \Illuminate\Validation\ValidationException::withMessages([$field => $message]);
    }
}
