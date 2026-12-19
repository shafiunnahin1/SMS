<?php

namespace App\Console\Commands;

use App\Models\{Institution, InstitutionDomain};
use App\Services\{DomainService, ModuleGate};
use App\Support\Tenancy;
use Illuminate\Console\Command;

// D270 CDM.1 (custom-domain.md "Jobs & Scheduler" VerifyPendingDomains, every 10 minutes): reads each pending domain's
// Cloudflare custom hostname; after 30 misses it fails. Also (D270 (3), Done-When "disabled within 10 minutes"): a domain
// whose institution is suspended / inactive or no longer has custom_domain is disabled and its hostname removed.
class DomainsVerifyPending extends Command
{
    protected $signature = 'domains:verify-pending';
    protected $description = 'Check pending custom domains at Cloudflare; disable domains of institutions that may no longer use one';

    public function handle(DomainService $domains, ModuleGate $gate): int
    {
        // the scheduler fan-out over every institution's domains (Tenancy::withoutTenancy); each one is handled AS its institution
        $rows = Tenancy::withoutTenancy(fn () => InstitutionDomain::anyInstitution()->whereIn('status', ['pending_dns', 'dns_verified', 'active'])->get());
        $institutions = Institution::whereIn('id', $rows->pluck('institution_id')->unique())->get()->keyBy('id');
        [$checked, $disabled, $errors] = [0, 0, 0];
        foreach ($rows as $row) {
            $institution = $institutions[$row->institution_id] ?? null;
            if (!$institution) continue;
            Tenancy::as($institution, function () use ($row, $institution, $domains, $gate, &$checked, &$disabled, &$errors) {
                $d = InstitutionDomain::find($row->id);
                if (!$d) return;
                if (in_array($institution->status, ['suspended', 'inactive'], true) || !$gate->feature($institution, 'custom_domain')) {
                    $domains->deactivate($d, 'disabled', __('errors.domain_feature_off'));
                    $disabled++;
                    return;
                }
                if ($d->status !== 'pending_dns') return;
                try {
                    $domains->verify($d);
                    $checked++;
                } catch (\App\Exceptions\BusinessException) {
                    $errors++;   // provider unavailable: try again in 10 minutes (already reported)
                }
            });
        }
        $this->info("{$checked} checked, {$disabled} disabled, {$errors} not reachable");
        return self::SUCCESS;
    }
}
