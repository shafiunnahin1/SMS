<?php

namespace Tests\Feature\Tenancy;

use App\Models\{AuditLog, Institution, InstitutionDomain, User};
use App\Services\Tenancy\{CustomHostnames, TenantResolver};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeCustomHostnames;
use Tests\TestCase;

// D260 SAP.3: the Super Admin approves, rejects, switches off and rechecks the institutions' own domains
class SuperDomainsTest extends TestCase
{
    use RefreshDatabase;

    private FakeCustomHostnames $cf;
    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->cf = new FakeCustomHostnames();
        $this->app->instance(CustomHostnames::class, $this->cf);
        config(['tenancy.require_approval' => true]);
        $this->super = User::create(['name' => 'S', 'email' => 's@x.test', 'password' => 'x', 'role' => 'super_admin']);
    }

    private function domain(Institution $i, string $name, string $status = 'dns_verified'): InstitutionDomain
    {
        $id = $this->cf->create($name)['id'];
        return Tenancy::as($i, fn () => InstitutionDomain::create(['institution_id' => $i->id, 'domain' => $name, 'status' => $status, 'is_primary' => $status === 'active',
            'verification_method' => 'cname', 'cloudflare_hostname_id' => $id]));
    }

    private function super(string $method, string $path, array $data = [])
    {
        return $this->api($method, 'admin.' . config('tenancy.base_domain'), "super/domains{$path}", $this->super, $data);
    }

    private function resolves(string $host): ?int { return app(TenantResolver::class)->resolve($host)?->id; }

    private function fresh(InstitutionDomain $d): InstitutionDomain { return Tenancy::withoutTenancy(fn () => InstitutionDomain::anyInstitution()->findOrFail($d->id)); }

    public function test_lists_every_institution_with_filter_search_and_the_waiting_count(): void
    {
        [$a, $b] = [$this->makeInstitution('sapone'), $this->makeInstitution('saptwo')];
        $this->domain($a, 'www.one.edu.bd');
        $this->domain($b, 'www.two.edu.bd', 'active');
        $r = $this->super('GET', '')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.waiting', 1)->assertJsonPath('meta.require_approval', true);
        $this->assertArrayNotHasKey('cloudflare_hostname_id', $r->json('data.0'));
        $this->super('GET', '?status=dns_verified')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.domain', 'www.one.edu.bd')->assertJsonPath('data.0.institution.name', $a->name);
        $this->super('GET', '?search=two.edu')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.institution.id', $b->id);
        $this->super('GET', '?search=' . urlencode('%'))->assertOk()->assertJsonCount(0, 'data');
        $this->super('GET', '?status=nothing')->assertStatus(422);
    }

    public function test_approval_opens_the_site_at_that_address(): void
    {
        $i = $this->makeInstitution('sapone');
        $d = $this->domain($i, 'www.one.edu.bd');
        $this->assertNull($this->resolves('www.one.edu.bd'));
        $this->super('POST', "/{$d->id}/approve")->assertOk()->assertJsonPath('data.status', 'active')->assertJsonPath('data.is_primary', true);
        $this->assertSame($i->id, $this->resolves('www.one.edu.bd'));
        $this->assertSame($this->super->id, (int) $this->fresh($d)->approved_by);
        $this->assertTrue(Tenancy::as($i, fn () => AuditLog::where('action', 'domain.activated')->exists()));
        $this->super('POST', "/{$d->id}/approve")->assertStatus(422)->assertJsonPath('error', 'domain_not_verified');
    }

    public function test_only_a_verified_domain_can_be_approved_or_rejected(): void
    {
        $d = $this->domain($this->makeInstitution('sapone'), 'www.one.edu.bd', 'pending_dns');
        $this->super('POST', "/{$d->id}/approve")->assertStatus(422)->assertJsonPath('error', 'domain_not_verified');
        $this->super('POST', "/{$d->id}/reject", ['reason' => 'x'])->assertStatus(422)->assertJsonPath('error', 'domain_not_verified');
        $this->super('POST', '/999999/approve')->assertNotFound();
    }

    public function test_a_rejection_needs_a_reason_and_keeps_it(): void
    {
        $i = $this->makeInstitution('sapone');
        $d = $this->domain($i, 'www.one.edu.bd');
        $this->super('POST', "/{$d->id}/reject")->assertStatus(422);
        $this->super('POST', "/{$d->id}/reject", ['reason' => 'অন্য প্রতিষ্ঠানের নাম'])->assertOk()->assertJsonPath('data.status', 'failed')->assertJsonPath('data.failure_reason', 'অন্য প্রতিষ্ঠানের নাম');
        $this->assertNull($this->resolves('www.one.edu.bd'));
        $this->assertTrue(Tenancy::as($i, fn () => AuditLog::where('action', 'domain.failed')->exists()));
    }

    public function test_switching_off_stops_the_address_at_once_and_gives_the_hostname_back(): void
    {
        $i = $this->makeInstitution('sapone');
        $d = $this->domain($i, 'www.one.edu.bd', 'active');
        $cf = $d->cloudflare_hostname_id;
        $this->assertSame($i->id, $this->resolves('www.one.edu.bd'));
        $this->super('POST', "/{$d->id}/disable")->assertOk()->assertJsonPath('data.status', 'disabled')->assertJsonPath('data.is_primary', false);
        $this->assertNull($this->resolves('www.one.edu.bd'));
        $this->assertContains($cf, $this->cf->deleted);
        $this->super('POST', "/{$d->id}/disable")->assertStatus(422)->assertJsonPath('error', 'domain_already_disabled');
        // checked again it starts over with a new hostname and comes back to the approval list, never straight to active
        $this->super('POST', "/{$d->id}/recheck")->assertOk()->assertJsonPath('data.status', 'pending_dns');
        $this->cf->set('www.one.edu.bd', 'active', 'active');
        $this->super('POST', "/{$d->id}/recheck")->assertOk()->assertJsonPath('data.status', 'dns_verified');
    }

    public function test_reading_an_active_domain_by_hand_never_fails_it(): void
    {
        $i = $this->makeInstitution('sapone');
        $d = $this->domain($i, 'www.one.edu.bd', 'active');
        $this->cf->set('www.one.edu.bd', 'moved', 'active');
        foreach (range(1, 4) as $_) $r = $this->super('POST', "/{$d->id}/recheck")->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertNotEmpty($r->json('data.failure_reason'));
        $this->assertSame(0, (int) $this->fresh($d)->check_attempts);
        $this->cf->down = true;
        $this->super('POST', "/{$d->id}/recheck")->assertStatus(503)->assertJsonPath('error', 'domain_provider_unavailable');
    }

    public function test_only_the_super_admin(): void
    {
        $i = $this->makeInstitution('sapone');
        $d = $this->domain($i, 'www.one.edu.bd');
        $r = $this->api('POST', $this->hostOf($i), "super/domains/{$d->id}/approve", $this->makeUser($i, 'admin'));
        $this->assertContains($r->status(), [403, 404]);
        $this->assertSame('dns_verified', $this->fresh($d)->status);
    }
}
