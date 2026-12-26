<?php

namespace App\Console\Commands;

use App\Models\{Institution, InstitutionDomain};
use App\Services\DomainService;
use App\Support\Tenancy;
use Illuminate\Console\Command;

// D270 CDM.1 (custom-domain.md RecheckActiveDomains, daily): an active domain whose Cloudflare hostname (or its certificate)
// is no longer active three days in a row becomes `failed` and stops resolving; the subdomain keeps working.
class DomainsRecheckActive extends Command
{
    protected $signature = 'domains:recheck-active';
    protected $description = 'Re-read every active custom domain at Cloudflare';

    public function handle(DomainService $domains): int
    {
        // the scheduler fan-out over every institution's active domains (Tenancy::withoutTenancy)
        $rows = Tenancy::withoutTenancy(fn () => InstitutionDomain::anyInstitution()->where('status', 'active')->get());
        $institutions = Institution::whereIn('id', $rows->pluck('institution_id')->unique())->get()->keyBy('id');
        [$checked, $failed] = [0, 0];
        foreach ($rows as $row) {
            if (!isset($institutions[$row->institution_id])) continue;
            Tenancy::as($institutions[$row->institution_id], function () use ($row, $domains, &$checked, &$failed) {
                $d = InstitutionDomain::find($row->id);
                if (!$d) return;
                try {
                    $checked++;
                    if ($domains->recheck($d)->status === 'failed') $failed++;
                } catch (\App\Exceptions\BusinessException) {
                    // provider unavailable: not counted against the domain
                }
            });
        }
        $this->info("{$checked} checked, {$failed} failed");
        return self::SUCCESS;
    }
}
