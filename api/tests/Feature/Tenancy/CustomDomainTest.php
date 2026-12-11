<?php

namespace Tests\Feature\Tenancy;

use App\Models\{AuditLog, Institution, InstitutionDomain, User};
use App\Services\DomainService;
use App\Services\Tenancy\{CustomHostnames, TenantResolver};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeCustomHostnames;
use Tests\TestCase;

// D270 CDM.1: an institution's own domain through Cloudflare for SaaS custom hostnames. A domain resolves the tenant only
// while `active`; it becomes ready only when Cloudflare says both the hostname and its certificate are active. No test calls
// the real API (G17): FakeCustomHostnames stands in for it.
class CustomDomainTest extends TestCase
{
    use RefreshDatabase;

    private FakeCustomHostnames $cf;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->cf = new FakeCustomHostnames();
        $this->app->instance(CustomHostnames::class, $this->cf);
        config(['tenancy.require_approval' => false, 'tenancy.max_domains' => 2]);
    }

    private function school(string $slug = 'cdmone', bool $feature = true): array
    {
        $i = $this->makeInstitution($slug);
        $i->forceFill(['enabled_modules' => ['custom_domain' => $feature]])->save();
        return [$i, $this->makeUser($i, 'admin'), $this->hostOf($i)];
    }

    private function add(string $host, User $admin, string $domain)
    {
        $this->travel(61)->seconds();   // adding and verifying are throttled to 6 a minute
        return $this->api('POST', $host, 'admin/domains', $admin, ['domain' => $domain]);
    }

    private function verify(string $host, User $admin, int $id)
    {
        $this->travel(61)->seconds();
        return $this->api('POST', $host, "admin/domains/{$id}/verify", $admin);
    }

    private function row(string $domain): InstitutionDomain
    {
        return Tenancy::withoutTenancy(fn () => InstitutionDomain::anyInstitution()->where('domain', $domain)->firstOrFail());
    }

    private function resolves(string $host): ?int
    {
        return app(TenantResolver::class)->resolve($host)?->id;
    }

    public function test_adding_a_domain_registers_it_at_cloudflare_and_waits_for_dns(): void
    {
        [$i, $admin, $host] = $this->school();
        $r = $this->add($host, $admin, ' https://WWW.Cdm-One.edu.bd/ ')->assertCreated();
        $r->assertJsonPath('data.domain', 'www.cdm-one.edu.bd')->assertJsonPath('data.status', 'pending_dns')
            ->assertJsonPath('data.dns.type', 'CNAME')->assertJsonPath('data.dns.value', config('tenancy.cname_target'))
            ->assertJsonMissingPath('data.cloudflare_hostname_id');
        $row = $this->row('www.cdm-one.edu.bd');
        $this->assertSame('cname', $row->verification_method);
        $this->assertSame($this->cf->idOf('www.cdm-one.edu.bd'), $row->cloudflare_hostname_id);
        $this->assertSame($i->id, $row->institution_id);
        $this->assertNull($this->resolves('www.cdm-one.edu.bd'), 'a pending domain must not resolve');
        $this->assertTrue(Tenancy::as($i, fn () => AuditLog::where('action', 'domain.added')->exists()));

        $list = $this->api('GET', $host, 'admin/domains', $admin)->assertOk();
        $list->assertJsonCount(1, 'data')->assertJsonPath('meta.cname_target', config('tenancy.cname_target'))
            ->assertJsonPath('meta.primary_url', 'https://' . $host);
    }

    public function test_it_becomes_active_and_primary_only_when_hostname_and_certificate_are_both_active(): void
    {
        [$i, $admin, $host] = $this->school();
        $id = $this->add($host, $admin, 'portal.cdm-one.edu.bd')->assertCreated()->json('data.id');

        // DNS seen, certificate not yet: still pending, with a plain reason
        $this->cf->set('portal.cdm-one.edu.bd', 'active', 'pending_validation');
        $r = $this->verify($host, $admin, $id)->assertOk();
        $r->assertJsonPath('data.status', 'pending_dns')->assertJsonPath('data.check_attempts', 1);
        $this->assertSame(__('errors.domain_ssl_pending'), $r->json('data.failure_reason'));
        $this->assertNull($this->resolves('portal.cdm-one.edu.bd'));

        // a resolver miss is cached; activation must forget it
        $this->cf->set('portal.cdm-one.edu.bd', 'active', 'active');
        $this->verify($host, $admin, $id)->assertOk()
            ->assertJsonPath('data.status', 'active')->assertJsonPath('data.is_primary', true);
        $this->assertSame($i->id, $this->resolves('portal.cdm-one.edu.bd'));
        $this->assertSame('https://portal.cdm-one.edu.bd', app(DomainService::class)->primaryUrl($i));
        $this->assertSame($i->id, $this->resolves($host), 'the platform subdomain keeps working');
    }

    public function test_with_approval_required_a_verified_domain_waits_for_the_super_admin(): void
    {
        config(['tenancy.require_approval' => true]);
        [$i, $admin, $host] = $this->school();
        $id = $this->add($host, $admin, 'cdm-one.com')->json('data.id');
        $this->cf->set('cdm-one.com', 'active', 'active');
        $this->verify($host, $admin, $id)->assertOk()->assertJsonPath('data.status', 'dns_verified');
        $this->assertNull($this->resolves('cdm-one.com'));
        // primary needs an active domain
        $this->api('POST', $host, "admin/domains/{$id}/primary", $admin)->assertStatus(422)->assertJsonPath('error', 'domain_not_active');

        $super = $this->makeUser(null, 'super_admin');
        Tenancy::as($i, fn () => app(DomainService::class)->approve(InstitutionDomain::findOrFail($id), $super->id));
        $row = $this->row('cdm-one.com');
        $this->assertSame('active', $row->status);
        $this->assertSame($super->id, $row->approved_by);
        $this->assertSame($i->id, $this->resolves('cdm-one.com'));
    }

    public function test_platform_reserved_duplicate_invalid_and_over_limit_domains_are_refused_without_calling_cloudflare(): void
    {
        [$a, $adminA, $hostA] = $this->school('cdma');
        [, $adminB, $hostB] = $this->school('cdmb');
        $this->add($hostA, $adminA, 'shared.edu.bd')->assertCreated();

        foreach (['schoolapp.com', 'other.schoolapp.com', config('tenancy.cname_target'), 'admin', 'not a domain', 'localhost', '10.0.0.1'] as $bad) {
            $this->add($hostB, $adminB, $bad)->assertStatus(422)->assertJsonValidationErrors('domain');
        }
        $this->add($hostB, $adminB, 'SHARED.edu.bd')->assertStatus(422)->assertJsonValidationErrors('domain');   // another institution has it
        $this->add($hostA, $adminA, 'shared.edu.bd')->assertStatus(422);                                          // already its own

        $this->add($hostA, $adminA, 'second.edu.bd')->assertCreated();
        $this->add($hostA, $adminA, 'third.edu.bd')->assertStatus(422)->assertJsonValidationErrors('domain');     // limit 2
        $this->assertCount(2, $this->cf->hostnames, 'only the two accepted domains reached Cloudflare');
    }

    public function test_without_the_custom_domain_flag_or_as_a_non_admin_the_endpoints_are_closed(): void
    {
        [, $admin, $host] = $this->school('cdmoff', false);
        $this->add($host, $admin, 'off.edu.bd')->assertStatus(403)->assertJsonPath('error', 'feature_not_available');
        $this->api('GET', $host, 'admin/domains', $admin)->assertStatus(403);

        [$i, , $host2] = $this->school('cdmon');
        $teacher = $this->makeUser($i, 'teacher');
        $this->add($host2, $teacher, 'on.edu.bd')->assertStatus(403);
        $this->assertSame([], $this->cf->hostnames);
    }

    public function test_bootstrap_tells_the_menu_whether_custom_domain_is_on(): void
    {
        // D270 CDM.2: the admin menu shows Domain only when its API is open; the override decides, as in the gate
        [, $admin, $host] = $this->school('cdmbootoff', false);
        $this->api('GET', $host, 'bootstrap', $admin)->assertOk()->assertJsonPath('data.features.custom_domain', false);
        [, $admin2, $host2] = $this->school('cdmbooton');
        $this->api('GET', $host2, 'bootstrap', $admin2)->assertOk()->assertJsonPath('data.features.custom_domain', true);
    }

    public function test_when_cloudflare_is_down_nothing_is_saved_and_a_removal_keeps_the_row(): void
    {
        [, $admin, $host] = $this->school();
        $this->cf->down = true;
        $this->add($host, $admin, 'down.edu.bd')->assertStatus(503)->assertJsonPath('error', 'domain_provider_unavailable');
        $this->assertSame(0, Tenancy::withoutTenancy(fn () => InstitutionDomain::anyInstitution()->count()));

        $this->cf->down = false;
        $id = $this->add($host, $admin, 'down.edu.bd')->assertCreated()->json('data.id');
        $this->cf->down = true;
        $this->api('DELETE', $host, "admin/domains/{$id}", $admin)->assertStatus(503);
        $this->assertNotNull($this->row('down.edu.bd'));
    }

    public function test_removing_a_domain_deletes_its_cloudflare_hostname_and_it_stops_resolving(): void
    {
        [$i, $admin, $host] = $this->school();
        $id = $this->add($host, $admin, 'gone.edu.bd')->json('data.id');
        $cfId = $this->cf->idOf('gone.edu.bd');
        $this->cf->set('gone.edu.bd', 'active', 'active');
        $this->verify($host, $admin, $id)->assertJsonPath('data.status', 'active');
        $this->assertSame($i->id, $this->resolves('gone.edu.bd'));

        $this->api('DELETE', $host, "admin/domains/{$id}", $admin)->assertOk();
        $this->assertContains($cfId, $this->cf->deleted);
        $this->assertNull($this->resolves('gone.edu.bd'));
        $this->assertSame('https://' . $host, app(DomainService::class)->primaryUrl($i));
    }

    public function test_the_sweep_disables_domains_of_a_suspended_institution_or_one_without_the_flag(): void
    {
        [$a, $adminA, $hostA] = $this->school('cdmsus');
        [$b, $adminB, $hostB] = $this->school('cdmflag');
        $idA = $this->add($hostA, $adminA, 'sus.edu.bd')->json('data.id');
        $idB = $this->add($hostB, $adminB, 'flag.edu.bd')->json('data.id');
        $this->add($hostB, $adminB, 'waiting.edu.bd')->assertCreated();
        foreach (['sus.edu.bd', 'flag.edu.bd'] as $d) $this->cf->set($d, 'active', 'active');
        $this->verify($hostA, $adminA, $idA)->assertJsonPath('data.status', 'active');
        $this->verify($hostB, $adminB, $idB)->assertJsonPath('data.status', 'active');
        $cfA = $this->cf->idOf('sus.edu.bd');

        $a->forceFill(['status' => 'suspended'])->save();
        $b->forceFill(['enabled_modules' => ['custom_domain' => false]])->save();
        $this->artisan('domains:verify-pending')->assertSuccessful();

        foreach (['sus.edu.bd', 'flag.edu.bd', 'waiting.edu.bd'] as $d) {
            $row = $this->row($d);
            $this->assertSame('disabled', $row->status, $d);
            $this->assertNull($row->cloudflare_hostname_id, $d);
            $this->assertNull($this->resolves($d), $d);
        }
        $this->assertContains($cfA, $this->cf->deleted);
        $this->assertSame($b->id, $this->resolves($hostB), 'the platform subdomain still works');
    }

    public function test_the_sweep_moves_a_ready_pending_domain_and_fails_one_after_thirty_misses(): void
    {
        [, $admin, $host] = $this->school();
        $this->add($host, $admin, 'ready.edu.bd')->assertCreated();
        $this->add($host, $admin, 'never.edu.bd')->assertCreated();
        $this->cf->set('ready.edu.bd', 'active', 'active');
        $this->artisan('domains:verify-pending')->assertSuccessful();
        $this->assertSame('active', $this->row('ready.edu.bd')->status);

        for ($n = 1; $n < DomainService::MAX_PENDING_CHECKS; $n++) $this->artisan('domains:verify-pending');
        $never = $this->row('never.edu.bd');
        $this->assertSame('failed', $never->status);
        $this->assertSame(DomainService::MAX_PENDING_CHECKS, $never->check_attempts);
        $this->assertNull($this->resolves('never.edu.bd'));

        // "Verify again" restarts a failed domain
        $this->verify($host, $admin, $never->id)->assertOk()
            ->assertJsonPath('data.status', 'pending_dns')->assertJsonPath('data.check_attempts', 1);
    }

    public function test_an_active_domain_failing_three_daily_rechecks_stops_resolving(): void
    {
        [$i, $admin, $host] = $this->school();
        $id = $this->add($host, $admin, 'flaky.edu.bd')->json('data.id');
        $this->cf->set('flaky.edu.bd', 'active', 'active');
        $this->verify($host, $admin, $id)->assertJsonPath('data.status', 'active');

        $this->cf->set('flaky.edu.bd', 'moved', 'pending_validation', ['custom hostname does not CNAME to this zone']);
        $this->artisan('domains:recheck-active')->assertSuccessful();
        $this->artisan('domains:recheck-active')->assertSuccessful();
        $this->assertSame('active', $this->row('flaky.edu.bd')->status, 'two misses are tolerated');
        $this->assertSame($i->id, $this->resolves('flaky.edu.bd'));
        $this->artisan('domains:recheck-active')->assertSuccessful();
        $row = $this->row('flaky.edu.bd');
        $this->assertSame('failed', $row->status);
        $this->assertStringContainsString('custom hostname does not CNAME', (string) $row->failure_reason);
        $this->assertNull($this->resolves('flaky.edu.bd'));
    }

    public function test_a_custom_domain_binds_only_its_own_institution(): void
    {
        [$a, $adminA, $hostA] = $this->school('cdmxa');
        [$b, $adminB, $hostB] = $this->school('cdmxb');
        $id = $this->add($hostA, $adminA, 'xa.edu.bd')->json('data.id');
        $this->cf->set('xa.edu.bd', 'active', 'active');
        $this->verify($hostA, $adminA, $id)->assertJsonPath('data.status', 'active');

        $this->api('GET', 'xa.edu.bd', 'admin/domains', $adminA)->assertOk()->assertJsonPath('data.0.domain', 'xa.edu.bd');
        $this->api('GET', 'xa.edu.bd', 'admin/domains', $adminB)->assertStatus(403);       // B's token on A's domain
        $this->verify($hostB, $adminB, $id)->assertNotFound(); // A's domain id under B
        $this->api('DELETE', $hostB, "admin/domains/{$id}", $adminB)->assertNotFound();
        $this->assertSame('active', $this->row('xa.edu.bd')->status);
    }

    public function test_primary_can_move_between_active_domains(): void
    {
        [$i, $admin, $host] = $this->school();
        $one = $this->add($host, $admin, 'one.edu.bd')->json('data.id');
        $two = $this->add($host, $admin, 'two.edu.bd')->json('data.id');
        foreach (['one.edu.bd', 'two.edu.bd'] as $d) $this->cf->set($d, 'active', 'active');
        $this->verify($host, $admin, $one)->assertJsonPath('data.is_primary', true);
        $this->verify($host, $admin, $two)->assertJsonPath('data.is_primary', false);

        $this->api('POST', $host, "admin/domains/{$two}/primary", $admin)->assertOk()->assertJsonPath('data.is_primary', true);
        $this->assertFalse((bool) $this->row('one.edu.bd')->is_primary);
        $this->assertSame('https://two.edu.bd', app(DomainService::class)->primaryUrl($i));
    }
}
