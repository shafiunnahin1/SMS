<?php

namespace Tests\Support;

use App\Services\Tenancy\CustomHostnameUnavailable;
use App\Services\Tenancy\CustomHostnames;

// D270: in-memory Cloudflare for SaaS custom hostnames for tests (no test calls the real API, G17). A test moves a hostname
// with set(); `down` makes every call fail like an unreachable provider.
class FakeCustomHostnames implements CustomHostnames
{
    /** @var array<string, array{id:string,hostname:string,status:string,ssl_status:string,errors:list<string>}> */
    public array $hostnames = [];
    public array $deleted = [];
    public bool $down = false;
    private int $next = 1;

    public function create(string $hostname): array
    {
        $this->guard();
        $id = 'cf-' . $this->next++;
        $this->hostnames[$id] = ['id' => $id, 'hostname' => $hostname, 'status' => 'pending', 'ssl_status' => 'pending_validation', 'errors' => []];
        return $this->answer($id);
    }

    public function get(string $id): array
    {
        $this->guard();
        if (!isset($this->hostnames[$id])) throw new CustomHostnameUnavailable('custom hostname provider refused: http 404');
        return $this->answer($id);
    }

    public function delete(string $id): void
    {
        $this->guard();
        $this->deleted[] = $id;
        unset($this->hostnames[$id]);
    }

    /** Move the hostname of $domain to a provider state, e.g. set('www.a.edu.bd', 'active', 'active') */
    public function set(string $hostname, string $status, string $sslStatus, array $errors = []): void
    {
        foreach ($this->hostnames as $id => $h) {
            if ($h['hostname'] === $hostname) $this->hostnames[$id] = array_merge($h, ['status' => $status, 'ssl_status' => $sslStatus, 'errors' => $errors]);
        }
    }

    public function idOf(string $hostname): ?string
    {
        foreach ($this->hostnames as $id => $h) if ($h['hostname'] === $hostname) return $id;
        return null;
    }

    private function answer(string $id): array
    {
        $h = $this->hostnames[$id];
        return ['id' => $id, 'status' => $h['status'], 'ssl_status' => $h['ssl_status'], 'errors' => $h['errors']];
    }

    private function guard(): void
    {
        if ($this->down) throw new CustomHostnameUnavailable('custom hostname provider unreachable');
    }
}
