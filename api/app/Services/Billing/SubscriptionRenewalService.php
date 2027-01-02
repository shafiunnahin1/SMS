<?php

namespace App\Services\Billing;

use App\Exceptions\BusinessException;
use App\Models\{Institution, User};
use App\Notifications\GeneralNotification;
use App\Support\{Money, Tenancy};
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

// D320 BIL.1 (amends D218 (4)): once a day every institution's paid modules whose period (or trial) ends within
// `renew_days_before` days - or ended less than the grace days ago - renew together from the central wallet: one quote
// (same cycle as the last period, a trial-only module monthly, the running coupon applied) and one debit, exactly as
// "pay from wallet". Never below zero and never part of a bill: a short wallet takes nothing and the admins are told once,
// on the first due day; D187 (3) grace and read-only follow unchanged. Switched off (`institutions.auto_renew`): nothing is
// taken. Admins are reminded `remind_days_before` days before a period ends. A renewed module's period moves on, so a
// second run the same day finds nothing due.
class SubscriptionRenewalService
{
    public function __construct(private ModuleEntitlementService $entitlements, private SubscriptionBillingService $billing) {}

    /** @return string renewed | short | off | none */
    public function run(Institution $institution, ?CarbonImmutable $now = null): string
    {
        $now ??= CarbonImmutable::now();
        $renewBy = $now->addDays((int) config('subscriptions.renew_days_before', 3));
        $grace = (int) config('subscriptions.grace_days', 7);
        $remind = (int) config('subscriptions.remind_days_before', 7);
        $due = []; $firstDay = false; $soon = [];
        foreach ($this->entitlements->all($institution) as $key => $s) {
            if ($s->status === 'cancelled' || $s->cancel_at_period_end) continue;
            if (($institution->enabled_modules[$key] ?? null) !== null) continue;                       // Super Admin override (D6)
            $end = $s->current_period_end ?? $s->trial_ends_at;
            if ($end === null) continue;
            $end = CarbonImmutable::parse($end);
            if ($end->greaterThan($now->addDays($remind - 1)) && $end->lessThanOrEqualTo($now->addDays($remind))) {
                $soon[] = ['module_key' => $key, 'billing_cycle' => $s->billing_cycle ?: 'monthly'];
            }
            if ($end->lessThanOrEqualTo($renewBy) && $now->lessThanOrEqualTo($end->addDays($grace))) {
                $due[] = ['module_key' => $key, 'billing_cycle' => $s->billing_cycle ?: 'monthly'];
                if ($end->greaterThan($renewBy->subDay())) $firstDay = true;
            }
        }
        if ($soon) $this->remind($institution, $soon, $now);
        if (!$due) return 'none';
        if (!$institution->auto_renew) return 'off';

        $quote = $this->quoteDropping($institution, $due, $now);
        if ($quote === null || (Money::toPaisa($quote['total']) === 0 && !$quote['coupon_id'])) return 'none';
        $ref = 'SUB' . $institution->id . 'A' . strtoupper(Str::random(8));                          // <= 20 chars, [A-Z0-9]
        try {
            $this->billing->payFromWallet($institution, $quote, $ref, null);
            return 'renewed';
        } catch (BusinessException $e) {
            if ($e->errorCode !== 'wallet_insufficient') throw $e;
            if ($firstDay) $this->notify($institution, __('wallet.renew_short_title'), __('wallet.renew_short_body', ['total' => $quote['total'], 'balance' => self::usable($institution->fresh())]), 'subscription_renew_short');
            return 'short';
        }
    }

    /** D320 BIL.3: the next automatic renewal - the day it is tried, the modules ending first and their price now - or null */
    public function next(Institution $institution, ?CarbonImmutable $now = null): ?array
    {
        $now ??= CarbonImmutable::now();
        $ends = [];
        foreach ($this->entitlements->all($institution) as $key => $s) {
            if ($s->status === 'cancelled' || $s->cancel_at_period_end || ($institution->enabled_modules[$key] ?? null) !== null) continue;
            $end = $s->current_period_end ?? $s->trial_ends_at;
            if ($end === null || CarbonImmutable::parse($end)->addDays((int) config('subscriptions.grace_days', 7))->lessThan($now)) continue;
            $ends[$key] = [CarbonImmutable::parse($end), $s->billing_cycle ?: 'monthly'];
        }
        if (!$ends) return null;
        $first = min(array_map(fn ($e) => $e[0], $ends));
        $items = [];
        foreach ($ends as $key => [$end, $cycle]) if ($end->lessThanOrEqualTo($first->endOfDay())) $items[] = ['module_key' => $key, 'billing_cycle' => $cycle];
        $quote = $this->quoteDropping($institution, $items, $now);
        if ($quote === null || Money::toPaisa($quote['total']) === 0) return null;
        $on = $first->subDays((int) config('subscriptions.renew_days_before', 3));
        return ['on' => ($on->lessThan($now) ? $now : $on)->toDateString(), 'period_end' => $first->toIso8601String(), 'total' => $quote['total'],
            'modules' => array_column($quote['lines'], 'module_key')];
    }

    /** A module whose companion is neither due nor paid cannot be priced; it is left out (it follows grace / read-only as before) */
    private function quoteDropping(Institution $institution, array $items, CarbonImmutable $now): ?array
    {
        while ($items) {
            try {
                return $this->billing->quote($institution, $items, $now);
            } catch (BusinessException $e) {
                if ($e->errorCode !== 'module_requires') throw $e;
                $bad = $e->params['module'] ?? null;
                $items = array_values(array_filter($items, fn ($it) => $it['module_key'] !== $bad));
                if ($bad === null) return null;
            }
        }
        return null;
    }

    private function remind(Institution $institution, array $items, CarbonImmutable $now): void
    {
        $quote = $this->quoteDropping($institution, $items, $now);
        if ($quote === null || Money::toPaisa($quote['total']) === 0) return;
        $key = $institution->auto_renew ? 'wallet.renew_remind_body' : 'wallet.renew_remind_off_body';
        $this->notify($institution, __('wallet.renew_remind_title'), __($key, ['total' => $quote['total'], 'balance' => self::usable($institution),
            'days' => (int) config('subscriptions.remind_days_before', 7)]), 'subscription_renew_remind');
    }

    /** D390 (2): what the wallet can pay a module bill with - the real balance and the gift money */
    private static function usable(Institution $i): string
    {
        return Money::format(Money::toPaisa((string) $i->sms_balance) + Money::toPaisa((string) $i->gift_balance));
    }

    private function notify(Institution $institution, string $title, string $body, string $type): void
    {
        Tenancy::as($institution, function () use ($title, $body, $type) {
            foreach (User::where('role', 'admin')->get() as $admin) $admin->notify(new GeneralNotification($title, $body, $type));
        });
    }
}
