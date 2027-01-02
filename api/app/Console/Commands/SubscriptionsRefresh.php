<?php

namespace App\Console\Commands;

use App\Models\Institution;
use App\Services\Billing\{ModuleEntitlementService, SubscriptionRenewalService};
use App\Support\Tenancy;
use Illuminate\Console\Command;

// D187 SUB.1: once a day, give every institution a row for each paid module of its type and store each row's current state
// (trial/active -> grace -> read_only). Access never waits for this: the gate computes the same state from the dates.
// D320 BIL.1: first, due modules renew from the wallet (SubscriptionRenewalService); one institution's error never stops the rest.
class SubscriptionsRefresh extends Command
{
    protected $signature = 'subscriptions:refresh';
    protected $description = 'Store the trial / grace / read-only state of every institution\'s module subscriptions';

    public function handle(ModuleEntitlementService $entitlements, SubscriptionRenewalService $renewals): int
    {
        $changed = 0; $renewed = 0;
        foreach (Institution::orderBy('id')->cursor() as $institution) {
            try {
                if ($renewals->run($institution) === 'renewed') $renewed++;
            } catch (\Throwable $e) {
                report($e);
            }
            Tenancy::as($institution, function () use ($institution, $entitlements, &$changed) {
                foreach ($entitlements->all($institution) as $row) {
                    $state = ModuleEntitlementService::effective($row);
                    if ($row->status !== 'cancelled' && $row->status !== $state) {
                        $row->update(['status' => $state]); $changed++;
                        // D218 WAL.2: entering grace - the admins are told how long until the module becomes read-only (pay from the wallet)
                        if ($state === 'grace') foreach (\App\Models\User::where('role', 'admin')->get() as $admin) {
                            $admin->notify(new \App\Notifications\GeneralNotification(__('wallet.grace_title'), __('wallet.grace_body', ['module' => $row->module_key, 'days' => (int) config('subscriptions.grace_days')]), 'subscription_grace', ['module_key' => $row->module_key]));
                        }
                    }
                }
            });
        }
        $this->info("module subscriptions: {$renewed} renewed, {$changed} changed");
        return self::SUCCESS;
    }
}
