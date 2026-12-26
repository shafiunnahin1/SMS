<?php

namespace Tests\Support;

use App\Services\Tenancy\{DomainRegistrar, RegistrarUnavailable};

// D281: in-memory Cloudflare Registrar for tests (no test calls the real API, G17). A test sets the price/availability of a
// name in $names, the state register() answers in $answer, and moves a registration with $regs; `down` fails every call.
class FakeDomainRegistrar implements DomainRegistrar
{
    /** name => ['registrable' => bool, 'reason' => ?string, 'tier' => string, 'currency' => string, 'registration_cost' => string, 'renewal_cost' => string] */
    public array $names = [];
    public string $answer = 'succeeded';
    /** name => ['state' => string, 'expires_at' => string, 'auto_renew' => bool] */
    public array $regs = [];
    public array $registered = [];
    public array $cnames = [];
    public array $autoRenewCalls = [];
    public bool $down = false;
    public bool $downOnRegister = false;   // reachable for the price check, unreachable for the registration

    public function check(string $domain): array
    {
        $this->guard();
        return $this->names[$domain] ?? ['registrable' => true, 'reason' => null, 'tier' => 'standard', 'currency' => 'USD', 'registration_cost' => '10.44', 'renewal_cost' => '10.44'];
    }

    public function register(string $domain): array
    {
        $this->guard();
        if ($this->downOnRegister) throw new RegistrarUnavailable('registrar unreachable');
        $this->registered[] = $domain;
        $this->regs[$domain] = ['state' => $this->answer, 'expires_at' => now()->addYear()->toIso8601String(), 'auto_renew' => false];
        return ['state' => $this->answer, 'error' => null];
    }

    public function workflow(string $domain): array
    {
        $this->guard();
        return ['state' => $this->regs[$domain]['state'] ?? 'failed', 'error' => null];
    }

    public function get(string $domain): array
    {
        $this->guard();
        $r = $this->regs[$domain] ?? throw new RegistrarUnavailable('registrar refused: http 404');
        return ['status' => 'active', 'expires_at' => $r['expires_at'], 'auto_renew' => $r['auto_renew']];
    }

    public function setAutoRenew(string $domain, bool $on): void
    {
        $this->guard();
        $this->autoRenewCalls[] = [$domain, $on];
        if (isset($this->regs[$domain])) $this->regs[$domain]['auto_renew'] = $on;
    }

    public function pointTo(string $domain, string $target): void
    {
        $this->guard();
        $this->cnames[$domain] = $target;
    }

    private function guard(): void
    {
        if ($this->down) throw new RegistrarUnavailable('registrar unreachable');
    }
}
