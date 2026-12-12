<?php

namespace App\Services\Tenancy;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

// D270 (docs/ops/custom-domain-cloudflare-saas.md §3): Cloudflare for SaaS custom hostnames on Laravel's Http client (no
// new package, G7). The zone-scoped token comes from config/tenancy.php (server .env only) and is never logged or returned.
class CloudflareCustomHostnames implements CustomHostnames
{
    public function create(string $hostname): array
    {
        $res = $this->call(fn (PendingRequest $h) => $h->post($this->url('custom_hostnames'), [
            'hostname' => $hostname,
            'ssl'      => ['method' => 'http', 'type' => 'dv', 'settings' => ['min_tls_version' => '1.2']],
        ]));
        return $this->normalise($res);
    }

    public function get(string $id): array
    {
        return $this->normalise($this->call(fn (PendingRequest $h) => $h->get($this->url('custom_hostnames/' . rawurlencode($id)))));
    }

    public function delete(string $id): void
    {
        $this->call(fn (PendingRequest $h) => $h->delete($this->url('custom_hostnames/' . rawurlencode($id))), allowMissing: true);
    }

    private function url(string $path): string
    {
        $zone = (string) config('tenancy.cloudflare.zone_id');
        return rtrim(config('tenancy.cloudflare.api_url'), '/') . '/zones/' . rawurlencode($zone) . '/' . $path;
    }

    private function call(\Closure $send, bool $allowMissing = false): ?Response
    {
        $token = (string) config('tenancy.cloudflare.api_token');
        if ($token === '' || (string) config('tenancy.cloudflare.zone_id') === '') {
            throw new CustomHostnameUnavailable('custom hostname provider is not configured');
        }
        try {
            $res = $send(Http::withToken($token)->acceptJson()->timeout((int) config('tenancy.cloudflare.timeout', 15)));
        } catch (ConnectionException) {
            throw new CustomHostnameUnavailable('custom hostname provider unreachable');
        }
        if ($allowMissing && $res->status() === 404) return null;
        if (!$res->successful() || $res->json('success') === false) {
            $codes = collect($res->json('errors') ?? [])->pluck('code')->filter()->implode(',');
            throw new CustomHostnameUnavailable('custom hostname provider refused: http ' . $res->status() . ($codes !== '' ? " codes {$codes}" : ''));
        }
        return $res;
    }

    private function normalise(?Response $res): array
    {
        $r = $res?->json('result') ?? [];
        $errors = array_merge(
            array_map('strval', (array) ($r['verification_errors'] ?? [])),
            collect($r['ssl']['validation_errors'] ?? [])->pluck('message')->filter()->map(fn ($m) => (string) $m)->all(),
        );
        return [
            'id'         => (string) ($r['id'] ?? ''),
            'status'     => (string) ($r['status'] ?? 'pending'),
            'ssl_status' => (string) ($r['ssl']['status'] ?? 'pending'),
            'errors'     => array_values(array_unique($errors)),
        ];
    }
}
