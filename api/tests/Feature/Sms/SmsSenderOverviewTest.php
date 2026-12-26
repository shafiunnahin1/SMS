<?php

namespace Tests\Feature\Sms;

use App\Models\{Institution, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D261 SAP.1: the Super Admin sees each institution's own SMS route read-only (D59 needs no approval); the key never leaves
class SmsSenderOverviewTest extends TestCase
{
    use RefreshDatabase;

    private function super(): User
    {
        return User::create(['name' => 'S', 'email' => 's@x.test', 'password' => 'x', 'role' => 'super_admin']);
    }

    public function test_lists_each_institutions_route_without_the_key(): void
    {
        $own = $this->makeInstitution('alpha');
        $own->forceFill(['sms_own_enabled' => true, 'sms_universal_enabled' => false, 'sms_sender_id' => 'ALPHASCH', 'sms_api_key' => 'secret-key-9876'])->save();
        $this->makeInstitution('beta')->forceFill(['sms_universal_enabled' => true])->save();

        $res = $this->api('GET', 'admin.' . config('tenancy.base_domain'), 'super/sms-senders', $this->super())->assertOk();

        $rows = collect($res->json('data'))->keyBy('name');
        $this->assertSame(['id' => $own->id, 'name' => 'Alpha', 'sender_id' => 'ALPHASCH', 'own_enabled' => true, 'universal_enabled' => false, 'has_api_key' => true],
            collect($rows['Alpha'])->except('changed_at')->all());
        $this->assertNull($rows['Alpha']['changed_at']);
        $this->assertFalse($rows['Beta']['has_api_key']);
        $this->assertTrue($rows['Beta']['universal_enabled']);
        $this->assertStringNotContainsString('secret-key', $res->getContent());
        $this->assertStringNotContainsString('9876', $res->getContent());
    }

    public function test_filters_to_own_routes_and_pages_with_a_cursor(): void
    {
        foreach (['a1', 'a2', 'a3'] as $s) $this->makeInstitution($s)->forceFill(['sms_own_enabled' => true, 'sms_sender_id' => strtoupper($s), 'sms_api_key' => 'k-12345678'])->save();
        $this->makeInstitution('b1');
        $host = 'admin.' . config('tenancy.base_domain');
        $super = $this->super();

        $first = $this->api('GET', $host, 'super/sms-senders?own=1&per_page=2', $super)->assertOk();
        $this->assertCount(2, $first->json('data'));
        $next = $this->api('GET', $host, 'super/sms-senders?own=1&per_page=2&cursor=' . $first->json('meta.next_cursor'), $super)->assertOk();
        $this->assertSame(['A3'], collect($next->json('data'))->pluck('sender_id')->all());
        $this->assertNull($next->json('meta.next_cursor'));
    }

    public function test_the_last_change_comes_from_the_own_route_audit_row(): void
    {
        $i = $this->makeInstitution('delta');
        \App\Models\AuditLog::create(['institution_id' => $i->id, 'user_id' => $this->super()->id, 'action' => 'sms_sender.updated', 'model' => 'Institution', 'model_id' => $i->id]);
        \Illuminate\Support\Facades\DB::table('audit_logs')->where('institution_id', $i->id)->update(['created_at' => '2026-12-01 10:00:00']);   // test data only
        $res = $this->api('GET', 'admin.' . config('tenancy.base_domain'), 'super/sms-senders', User::where('role', 'super_admin')->first())->assertOk();
        $this->assertStringStartsWith('2026-12-01T', $res->json('data.0.changed_at'));
    }

    public function test_only_the_super_admin(): void
    {
        $school = $this->makeInstitution('gamma');
        $admin = User::create(['institution_id' => $school->id, 'name' => 'A', 'email' => 'a@x.test', 'password' => 'x', 'role' => 'admin']);
        $this->api('GET', 'admin.' . config('tenancy.base_domain'), 'super/sms-senders', $admin)->assertForbidden();
        $this->api('GET', 'admin.' . config('tenancy.base_domain'), 'super/sms-senders')->assertUnauthorized();
    }
}
