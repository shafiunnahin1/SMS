<?php

namespace App\Services\Tenancy;

use App\Models\{Institution, InstitutionDomain};
use App\Support\Tenancy;
use Illuminate\Support\Facades\Cache;

// A host is a platform subdomain ({slug}.base) or, D270 CDM.1, an institution's own domain - only while that domain is
// `active` (docs/modules/custom-domain.md). Every domain status change calls forget() so the 10-minute cache never outlives it.
class TenantResolver
{
    public function isCentralHost(string $host): bool
    {
        return in_array($host, config('tenancy.central_domains'), true);
    }

    public function resolve(string $host): ?Institution
    {
        $id = Cache::remember("tenant:host:{$host}", 600, fn () => $this->lookupId($host));

        return $id ? Institution::find($id) : null;
    }

    private function lookupId(string $host): ?int
    {
        $base = '.' . config('tenancy.base_domain');

        // Platform subdomain: {slug}.APP_BASE_DOMAIN (exactly one label)
        if (str_ends_with($host, $base)) {
            $slug = substr($host, 0, -strlen($base));
            if ($slug === '' || str_contains($slug, '.')
                || in_array($slug, config('tenancy.reserved_slugs'), true)) {
                return null;
            }
            return Institution::where('slug', $slug)->value('id');
        }

        // the tenant lookup by host (Tenancy::withoutTenancy): an active custom domain of any institution
        return Tenancy::withoutTenancy(fn () => InstitutionDomain::anyInstitution()->where('domain', $host)->where('status', 'active')->value('institution_id'));
    }

    public function forget(string $host): void
    {
        Cache::forget("tenant:host:{$host}");
    }
}
