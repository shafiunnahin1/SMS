<?php

namespace App\Services\Tenancy;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

// D281 (docs/modules/custom-domain.md Part H; Cloudflare Registrar API): the platform account's registrar on Laravel's Http
// client (no new package, G7). The token and account id come from config/tenancy.php (server .env only), never logged or returned.
class CloudflareRegistrar implements DomainRegistrar
{
    public function check(string $domain): array
    {
        $res = $this->call(fn (PendingRequest $h) => $h->post($this->account('registrar/domain-check'), ['domains' => [$domain]]));
        $row = collect($res->json('result.domains') ?? [])->firstWhere('name', $domain) ?? [];
        return [
            'registrable' => (bool) ($row['registrable'] ?? false), 'reason' => $row['reason'] ?? null, 'tier' => $row['tier'] ?? null,
            'currency' => $row['pricing']['currency'] ?? null, 'registration_cost' => $row['pricing']['registration_cost'] ?? null,
            'renewal_cost' => $row['pricing']['renewal_cost'] ?? null,
        ];
    }

    public function register(string $domain): array
    {
        return $this->state($this->call(fn (PendingRequest $h) => $h->post($this->account('registrar/registrations'),
            ['domain_name' => $domain, 'years' => 1, 'auto_renew' => false])));
    }

    public function workflow(string $domain): array
    {
        return $this->state($this->call(fn (PendingRequest $h) => $h->get($this->account('registrar/registrations/' . rawurlencode($domain) . '/registration-status'))));
    }

    public function get(string $domain): array
    {
        $r = $this->call(fn (PendingRequest $h) => $h->get($this->account('registrar/registrations/' . rawurlencode($domain))))->json('result') ?? [];
        return ['status' => $r['status'] ?? null, 'expires_at' => $r['expires_at'] ?? null, 'auto_renew' => (bool) ($r['auto_renew'] ?? false)];
    }

    public function setAutoRenew(string $domain, bool $on): void
    {
        $this->call(fn (PendingRequest $h) => $h->patch($this->account('registrar/registrations/' . rawurlencode($domain)), ['auto_renew' => $on]));
    }

    public function pointTo(string $domain, string $target): void
    {
        $zones = $this->call(fn (PendingRequest $h) => $h->get($this->base('zones'), ['name' => $domain, 'account.id' => $this->accountId()]))->json('result') ?? [];
        $zone = $zones[0]['id'] ?? null;
        if (!$zone) throw new RegistrarUnavailable('the domain zone is not there yet');
        $records = $this->base('zones/' . rawurlencode($zone) . '/dns_records');
        $have = $this->call(fn (PendingRequest $h) => $h->get($records, ['type' => 'CNAME', 'name' => $domain]))->json('result') ?? [];
        if ($have !== []) return;
        $this->call(fn (PendingRequest $h) => $h->post($records, ['type' => 'CNAME', 'name' => $domain, 'content' => $target, 'proxied' => false, 'ttl' => 1]));
    }

    private function state(Response $res): array
    {
        return ['state' => (string) ($res->json('result.state') ?? 'pending'), 'error' => $res->json('result.error.code') ? (string) $res->json('result.error.code') : null];
    }

    private function accountId(): string
    {
        return (string) config('tenancy.cloudflare.account_id');
    }

    private function base(string $path): string
    {
        return rtrim((string) config('tenancy.cloudflare.api_url'), '/') . '/' . $path;
    }

    private function account(string $path): string
    {
        return $this->base('accounts/' . rawurlencode($this->accountId()) . '/' . $path);
    }

    private function call(\Closure $send): Response
    {
        $token = (string) config('tenancy.cloudflare.api_token');
        if ($token === '' || $this->accountId() === '') throw new RegistrarUnavailable('registrar is not configured');
        try {
            $res = $send(Http::withToken($token)->acceptJson()->timeout((int) config('tenancy.cloudflare.timeout', 15)));
        } catch (ConnectionException) {
            throw new RegistrarUnavailable('registrar unreachable');
        }
        if (!$res->successful() || $res->json('success') === false) {
            $codes = collect($res->json('errors') ?? [])->pluck('code')->filter()->implode(',');
            throw new RegistrarUnavailable('registrar refused: http ' . $res->status() . ($codes !== '' ? " codes {$codes}" : ''));
        }
        return $res;
    }
}
