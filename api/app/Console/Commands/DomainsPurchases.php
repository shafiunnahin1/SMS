<?php

namespace App\Console\Commands;

use App\Models\{DomainPurchase, Institution};
use App\Services\DomainPurchaseService;
use App\Support\Tenancy;
use Illuminate\Console\Command;

// D281 CDM.3 (custom-domain.md Part H, every 10 minutes): pending registrations are polled; registered domains are attached
// (custom hostname + CNAME) when that step failed earlier; the renewal cycle (notice 60 days, wallet 45 -> 35 days, auto-renew
// only after a wallet payment, expiry) and the daily auto-renew read run here. Each purchase is handled AS its institution.
class DomainsPurchases extends Command
{
    protected $signature = 'domains:purchases';
    protected $description = 'Poll pending domain registrations and run the wallet renewal cycle of bought domains';

    public function handle(DomainPurchaseService $purchases): int
    {
        $rows = Tenancy::withoutTenancy(fn () => DomainPurchase::anyInstitution()->whereIn('status', ['pending', 'registered'])->get());
        $institutions = Institution::whereIn('id', $rows->pluck('institution_id')->unique())->get()->keyBy('id');
        $done = 0;
        foreach ($rows as $row) {
            $institution = $institutions[$row->institution_id] ?? null;
            if (!$institution) continue;
            Tenancy::as($institution, function () use ($row, $purchases, &$done) {
                $p = DomainPurchase::find($row->id);
                if (!$p) return;
                try {
                    $purchases->sweep($p);
                    $done++;
                } catch (\Throwable $e) {
                    report($e);   // one purchase never stops the others
                }
            });
        }
        $this->info("{$done} purchases checked");
        return self::SUCCESS;
    }
}
