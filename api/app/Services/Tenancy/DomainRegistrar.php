<?php

namespace App\Services\Tenancy;

// D281 CDM.3 (docs/modules/custom-domain.md Part H): buying a domain in the platform's Cloudflare account. Tests bind a fake (G17).
interface DomainRegistrar
{
    /** domain-check: ['registrable' => bool, 'reason' => ?string, 'tier' => ?string, 'currency' => ?string, 'registration_cost' => ?string, 'renewal_cost' => ?string] */
    public function check(string $domain): array;

    /** register for one year, auto-renew off: ['state' => pending|in_progress|blocked|action_required|succeeded|failed, 'error' => ?string] */
    public function register(string $domain): array;

    /** the registration workflow: same shape as register() */
    public function workflow(string $domain): array;

    /** the registration: ['status' => ?string, 'expires_at' => ?string, 'auto_renew' => bool] */
    public function get(string $domain): array;

    public function setAutoRenew(string $domain, bool $on): void;

    /** a DNS-only CNAME at the apex of the domain's own zone to the platform target (idempotent) */
    public function pointTo(string $domain, string $target): void;
}
