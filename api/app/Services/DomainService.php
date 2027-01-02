<?php

namespace App\Services;

use App\Models\{AuditLog, Institution, InstitutionDomain};
use App\Services\Tenancy\{CustomHostnameUnavailable, CustomHostnames, TenantResolver};
use App\Support\Tenancy;
use Illuminate\Validation\ValidationException;

// docs/modules/custom-domain.md (state machine, primaryUrl) as amended by D270 (docs/ops/custom-domain-cloudflare-saas.md):
// a domain is registered as a Cloudflare for SaaS custom hostname; ownership and the certificate are that hostname's
// status. pending_dns -> dns_verified (both Cloudflare statuses active) -> active (at once, or after Super Admin approval
// when DOMAIN_REQUIRE_APPROVAL). Only `active` resolves a tenant; every status change forgets the host cache.
class DomainService
{
    public const MAX_PENDING_CHECKS = 30;   // ~5 hours at one check per 10 minutes
    public const MAX_ACTIVE_FAILURES = 3;   // three daily rechecks in a row

    public function __construct(private TenantResolver $resolver, private CustomHostnames $hostnames) {}

    /** "HTTPS://Portal.School.edu.bd/login" -> "portal.school.edu.bd" */
    public function normalize(string $input): string
    {
        $d = strtolower(trim($input));
        $d = preg_replace('#^[a-z]+://#', '', $d);
        $d = explode('/', $d)[0];
        $d = explode('?', $d)[0];
        $d = explode(':', $d)[0];
        return rtrim($d, '.');
    }

    public function add(Institution $institution, string $input, int $userId): InstitutionDomain
    {
        $domain = $this->assertAddable($institution, $input);

        $hostname = $this->register($domain);   // a provider failure saves nothing
        $d = InstitutionDomain::create(['institution_id' => $institution->id, 'domain' => $domain, 'status' => 'pending_dns',
            'verification_method' => 'cname', 'cloudflare_hostname_id' => $hostname['id'], 'created_by' => $userId]);
        AuditLog::record('domain.added', $d);
        return $d;
    }

    /** The D270 checks (format, platform host, taken, limit) without saving anything; D281 runs them before taking money. */
    public function assertAddable(Institution $institution, string $input): string
    {
        $domain = $this->normalize($input);
        $base   = (string) config('tenancy.base_domain');
        $fail   = fn (string $key) => throw ValidationException::withMessages(['domain' => __("errors.{$key}")]);

        if (!preg_match('/^(?=.{4,191}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $domain)) $fail('domain_invalid');
        // never a host under the platform's base domain, a central host or a reserved name (D270 (6))
        $first = explode('.', $domain)[0];
        if ($domain === $base || str_ends_with($domain, '.' . $base) || $this->resolver->isCentralHost($domain)
            || $domain === config('tenancy.cname_target') || in_array($domain, config('tenancy.reserved_slugs'), true)) $fail('domain_platform');
        if (Tenancy::withoutTenancy(fn () => InstitutionDomain::anyInstitution()->where('domain', $domain)->exists())) $fail('domain_taken');
        if (InstitutionDomain::forInstitution($institution->id)->count() >= (int) config('tenancy.max_domains')) {
            throw ValidationException::withMessages(['domain' => __('errors.domain_limit', ['max' => (int) config('tenancy.max_domains')])]);
        }
        return $domain;
    }

    /** Read the provider's state once. A `failed` or (feature-)`disabled` domain starts again: a new hostname if needed, counter 0. */
    public function verify(InstitutionDomain $d): InstitutionDomain
    {
        if (in_array($d->status, ['failed', 'disabled'], true)) {
            if (!$d->cloudflare_hostname_id) $d->cloudflare_hostname_id = $this->register($d->domain)['id'];
            $d->fill(['status' => 'pending_dns', 'check_attempts' => 0, 'failure_reason' => null]);
        }
        if (!in_array($d->status, ['pending_dns', 'dns_verified'], true)) return $d;   // active: nothing to do here

        $h = $this->read($d);
        $d->check_attempts = (int) $d->check_attempts + 1;
        $d->last_checked_at = now();
        if ($this->ready($h)) {
            $d->failure_reason = null;
            $d->dns_verified_at ??= now();
            $d->ssl_issued_at ??= now();
            if ($d->status === 'pending_dns') {
                $d->status = config('tenancy.require_approval') ? 'dns_verified' : 'active';
                $d->save();
                if ($d->status === 'active') $this->onActivated($d, null);
                else AuditLog::record('domain.dns_verified', $d);
                return $d;
            }
        } else {
            $d->failure_reason = $this->reason($h);
            if ($d->status === 'pending_dns' && $d->check_attempts >= self::MAX_PENDING_CHECKS) {
                $d->status = 'failed';
                AuditLog::record('domain.failed', $d);
                app(\App\Services\Notifications\OfficeAnnouncer::class)->domain($d, 'failed');   // D365 PUSH.3
            }
        }
        $d->save();
        return $d;
    }

    /** Daily: an active domain whose hostname stops being active three times in a row fails (and stops resolving).
     *  $count = false: read by hand (SAP.3) - a miss is shown but is not one of the three days */
    public function recheck(InstitutionDomain $d, bool $count = true): InstitutionDomain
    {
        if ($d->status !== 'active') return $d;
        $h = $this->read($d);
        $d->last_checked_at = now();
        if ($this->ready($h)) {
            $d->fill(['check_attempts' => 0, 'failure_reason' => null])->save();
            return $d;
        }
        if ($count) $d->check_attempts = (int) $d->check_attempts + 1;
        $d->failure_reason = $this->reason($h);
        $d->save();
        if ($count && $d->check_attempts >= self::MAX_ACTIVE_FAILURES) $this->deactivate($d, 'failed', $d->failure_reason);
        return $d;
    }

    /** Super Admin approval (SAP.3 screen) of a dns_verified domain */
    public function approve(InstitutionDomain $d, int $superAdminId): InstitutionDomain
    {
        if ($d->status !== 'dns_verified') throw new \App\Exceptions\BusinessException('domain not verified', 'domain_not_verified', 422);
        $d->fill(['status' => 'active', 'approved_by' => $superAdminId])->save();
        $this->onActivated($d, $superAdminId);
        return $d;
    }

    /** Super Admin refusal (SAP.3 screen) of a dns_verified domain; the reason is shown on the institution's domain page */
    public function reject(InstitutionDomain $d, string $reason): InstitutionDomain
    {
        if ($d->status !== 'dns_verified') throw new \App\Exceptions\BusinessException('domain not verified', 'domain_not_verified', 422);
        $this->deactivate($d, 'failed', $reason);
        app(\App\Services\Notifications\OfficeAnnouncer::class)->domain($d, 'failed');
        return $d;
    }

    public function makePrimary(InstitutionDomain $d): InstitutionDomain
    {
        if ($d->status !== 'active') throw new \App\Exceptions\BusinessException('domain not active', 'domain_not_active', 422);
        InstitutionDomain::forInstitution($d->institution_id)->where('id', '!=', $d->id)->update(['is_primary' => 0]);
        $d->fill(['is_primary' => 1])->save();
        AuditLog::record('domain.primary', $d);
        return $d;
    }

    /** Stop resolving; `disabled` also gives the hostname back to Cloudflare (D270 (3)), `failed` keeps it for "Verify again" */
    public function deactivate(InstitutionDomain $d, string $status, ?string $reason = null): void
    {
        if ($status === 'disabled') $this->release($d);
        $d->fill(['status' => $status, 'is_primary' => 0, 'failure_reason' => $reason])->save();
        $this->resolver->forget($d->domain);
        AuditLog::record("domain.{$status}", $d);
    }

    /** Removing a domain: the hostname is deleted at Cloudflare and the row goes (a domain is not money, D32 does not apply) */
    public function remove(InstitutionDomain $d): void
    {
        if ($d->cloudflare_hostname_id) {
            try {
                $this->hostnames->delete($d->cloudflare_hostname_id);   // first: a refused delete keeps the row, so it can be retried
            } catch (CustomHostnameUnavailable $e) {
                report($e);
                throw new \App\Exceptions\BusinessException('domain provider unavailable', 'domain_provider_unavailable', 503);
            }
        }
        AuditLog::record('domain.removed', $d, ['domain' => $d->domain]);
        $this->resolver->forget($d->domain);
        $d->delete();
    }

    /** The URL used in every SMS, email, PDF QR code and payment redirect */
    public function primaryUrl(Institution $institution): string
    {
        $custom = InstitutionDomain::forInstitution($institution->id)->where('status', 'active')->where('is_primary', 1)->value('domain');
        return 'https://' . ($custom ?? $institution->slug . '.' . config('tenancy.base_domain'));
    }

    private function onActivated(InstitutionDomain $d, ?int $by): void
    {
        $d->forceFill(['activated_at' => now(), 'check_attempts' => 0, 'failure_reason' => null])->save();   // the daily recheck counts its own misses
        if (!InstitutionDomain::forInstitution($d->institution_id)->where('is_primary', 1)->exists()) $d->forceFill(['is_primary' => 1])->save();
        $this->resolver->forget($d->domain);
        AuditLog::record('domain.activated', $d, $by ? ['approved_by' => $by] : []);
        app(\App\Services\Notifications\OfficeAnnouncer::class)->domain($d, 'active');   // D365 PUSH.3
    }

    private function register(string $domain): array
    {
        try {
            return $this->hostnames->create($domain);
        } catch (CustomHostnameUnavailable $e) {
            report($e);
            throw new \App\Exceptions\BusinessException('domain provider unavailable', 'domain_provider_unavailable', 503);
        }
    }

    private function read(InstitutionDomain $d): array
    {
        try {
            return $this->hostnames->get((string) $d->cloudflare_hostname_id);
        } catch (CustomHostnameUnavailable $e) {
            report($e);
            throw new \App\Exceptions\BusinessException('domain provider unavailable', 'domain_provider_unavailable', 503);
        }
    }

    private function release(InstitutionDomain $d): void
    {
        if (!$d->cloudflare_hostname_id) return;
        try {
            $this->hostnames->delete($d->cloudflare_hostname_id);
            $d->cloudflare_hostname_id = null;
        } catch (CustomHostnameUnavailable $e) {
            report($e);   // the row still stops resolving; the hostname id stays so a later removal can retry
        }
    }

    private function ready(array $h): bool
    {
        return $h['status'] === 'active' && $h['ssl_status'] === 'active';
    }

    /** Plain Bangla for the admin (D270 (3)); the provider's own words follow, cut to the column */
    private function reason(array $h): string
    {
        $base = $h['status'] === 'active' ? __('errors.domain_ssl_pending') : __('errors.domain_dns_pending', ['target' => config('tenancy.cname_target')]);
        $extra = $h['errors'] ? ' (' . implode('; ', $h['errors']) . ')' : '';
        return mb_substr($base . $extra, 0, 255);
    }
}
