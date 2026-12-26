<?php

namespace Tests\Feature\Tenancy;

use App\Models\{DomainPurchase, Institution, InstitutionDomain, PlatformSetting, SmsCreditTransaction, User};
use App\Services\DomainPurchaseService;
use App\Services\Tenancy\{CustomHostnames, DomainRegistrar};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Support\{FakeCustomHostnames, FakeDomainRegistrar};
use Tests\TestCase;

// D281 CDM.3 (docs/modules/custom-domain.md Part H): buying a non-.bd domain through Cloudflare Registrar, paid from the
// wallet; the renewal is paid from the wallet before auto-renew is ever switched on. No test calls the real API (G17).
class DomainPurchaseTest extends TestCase
{
    use RefreshDatabase;

    private FakeDomainRegistrar $reg;
    private FakeCustomHostnames $cf;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->cf = new FakeCustomHostnames();
        $this->reg = new FakeDomainRegistrar();
        $this->app->instance(CustomHostnames::class, $this->cf);
        $this->app->instance(DomainRegistrar::class, $this->reg);
        config(['tenancy.require_approval' => false, 'tenancy.max_domains' => 2]);
        PlatformSetting::write(DomainPurchaseService::SETTING, ['enabled' => true, 'usd_rate' => '122.50', 'fee' => '200.00']);
    }

    /** 10.44 USD x 122.50 = 1278.90 -> 1279 taka + 200 fee */
    private const PRICE = '1479.00';

    private function school(string $slug = 'dpone', string $balance = '5000.00', bool $feature = true): array
    {
        $i = $this->makeInstitution($slug);
        $i->forceFill(['enabled_modules' => ['custom_domain' => $feature], 'sms_balance' => $balance])->save();
        return [$i, $this->makeUser($i, 'admin'), $this->hostOf($i)];
    }

    private function buy(string $host, User $admin, string $domain, string $amount = self::PRICE)
    {
        $this->travel(61)->seconds();   // buying is throttled to 6 a minute
        return $this->api('POST', $host, 'admin/domain-purchases', $admin, ['domain' => $domain, 'amount' => $amount]);
    }

    private function purchase(string $domain): DomainPurchase
    {
        return Tenancy::withoutTenancy(fn () => DomainPurchase::anyInstitution()->where('domain', $domain)->firstOrFail());
    }

    private function ledger(Institution $i): \Illuminate\Support\Collection
    {
        return Tenancy::as($i, fn () => SmsCreditTransaction::orderBy('id')->get(['type', 'amount', 'reference']));
    }

    private function balance(Institution $i): string
    {
        return (string) $i->fresh()->sms_balance;
    }

    private function sweep(): void
    {
        $this->artisan('domains:purchases')->assertSuccessful();
    }

    public function test_quote_gives_the_taka_price_and_refuses_bd_premium_and_taken_names(): void
    {
        [, $admin, $host] = $this->school();
        $this->api('POST', $host, 'admin/domain-purchases/check', $admin, ['domain' => 'https://DpOne-School.com/'])->assertOk()
            ->assertJsonPath('data.domain', 'dpone-school.com')->assertJsonPath('data.available', true)
            ->assertJsonPath('data.amount', self::PRICE)->assertJsonPath('data.years', 1)->assertJsonMissingPath('data._usd');

        $this->api('POST', $host, 'admin/domain-purchases/check', $admin, ['domain' => 'dpone.com.bd'])->assertOk()
            ->assertJsonPath('data.available', false)->assertJsonPath('data.reason', 'extension_not_supported')->assertJsonPath('data.amount', null);
        $this->assertSame([], $this->reg->registered);

        $this->reg->names['gold.com'] = ['registrable' => true, 'reason' => null, 'tier' => 'premium', 'currency' => 'USD', 'registration_cost' => '900', 'renewal_cost' => '900'];
        $this->reg->names['owned.com'] = ['registrable' => false, 'reason' => 'domain_unavailable', 'tier' => null, 'currency' => null, 'registration_cost' => null, 'renewal_cost' => null];
        $this->reg->names['euro.com'] = ['registrable' => true, 'reason' => null, 'tier' => 'standard', 'currency' => 'EUR', 'registration_cost' => '9', 'renewal_cost' => '9'];
        $this->api('POST', $host, 'admin/domain-purchases/check', $admin, ['domain' => 'gold.com'])->assertJsonPath('data.reason', 'domain_premium');
        $this->api('POST', $host, 'admin/domain-purchases/check', $admin, ['domain' => 'owned.com'])->assertJsonPath('data.reason', 'domain_unavailable');
        $this->api('POST', $host, 'admin/domain-purchases/check', $admin, ['domain' => 'euro.com'])->assertJsonPath('data.reason', 'price_unavailable');
        // the D270 checks run first: a platform host is a field error
        $this->api('POST', $host, 'admin/domain-purchases/check', $admin, ['domain' => 'x.' . config('tenancy.base_domain')])->assertStatus(422)->assertJsonValidationErrors('domain');

        $this->reg->down = true;
        $this->api('POST', $host, 'admin/domain-purchases/check', $admin, ['domain' => 'dpone-school.com'])->assertStatus(503)->assertJsonPath('error', 'domain_provider_unavailable');
    }

    public function test_the_price_rounds_up_and_never_uses_float(): void
    {
        $this->assertSame(127900 + 20000, DomainPurchaseService::price('10.44', '122.50', '200'));
        $this->assertSame(1000, DomainPurchaseService::price('0.091', '100', '0'));   // a third dollar decimal rounds up: 0.10 USD -> 10 taka
        $this->assertSame(12300, DomainPurchaseService::price('1.00', '122.0001', '0'));
    }

    public function test_buying_debits_the_wallet_once_and_sets_the_domain_up(): void
    {
        [$i, $admin, $host] = $this->school();
        $this->buy($host, $admin, 'dpone-school.com')->assertCreated()
            ->assertJsonPath('data.domain', 'dpone-school.com')->assertJsonPath('data.status', 'registered')
            ->assertJsonPath('data.amount', self::PRICE)->assertJsonPath('data.auto_renew', false)->assertJsonMissingPath('data.usd_rate');

        $this->assertSame(['dpone-school.com'], $this->reg->registered);
        $this->assertSame('3521.00', $this->balance($i));
        $this->assertSame([['type' => 'domain', 'amount' => '-1479.00']], $this->ledger($i)->map(fn ($t) => ['type' => $t->type, 'amount' => (string) $t->amount])->all());
        $p = $this->purchase('dpone-school.com');
        $this->assertSame("domain_purchase:{$p->id}", $this->ledger($i)->first()->reference);
        $d = Tenancy::withoutTenancy(fn () => InstitutionDomain::anyInstitution()->findOrFail($p->institution_domain_id));
        $this->assertSame('pending_dns', $d->status);
        $this->assertNotNull($this->cf->idOf('dpone-school.com'));
        $this->assertSame(config('tenancy.cname_target'), $this->reg->cnames['dpone-school.com']);
        $this->assertNotNull($p->expires_at);

        // the same name is not sold twice, and a second sweep never charges again
        $this->buy($host, $admin, 'dpone-school.com')->assertStatus(422);
        $this->sweep();
        $this->assertCount(1, $this->ledger($i));

        $this->api('GET', $host, 'admin/domain-purchases', $admin)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.enabled', true)->assertJsonPath('meta.fee', '200.00');
    }

    public function test_a_changed_price_or_a_low_wallet_takes_nothing(): void
    {
        [$i, $admin, $host] = $this->school('dptwo', '1000.00');
        $this->buy($host, $admin, 'dptwo.com', '1400.00')->assertStatus(409)->assertJsonPath('error', 'domain_price_changed');
        $this->buy($host, $admin, 'dptwo.com')->assertStatus(422)->assertJsonPath('error', 'wallet_balance_too_low');
        $this->assertSame([], $this->reg->registered);
        $this->assertSame('1000.00', $this->balance($i));
        $this->assertCount(0, $this->ledger($i));
        $this->assertSame(0, Tenancy::as($i, fn () => DomainPurchase::count()));
    }

    public function test_a_provider_failure_or_a_refused_registration_returns_the_whole_amount(): void
    {
        [$i, $admin, $host] = $this->school('dpthree');
        $super = $this->makeUser(null, 'super_admin');

        $this->reg->answer = 'failed';
        $this->buy($host, $admin, 'dpthree-a.com')->assertCreated()->assertJsonPath('data.status', 'refunded');
        $this->reg->answer = 'action_required';
        $this->buy($host, $admin, 'dpthree-b.com')->assertCreated()->assertJsonPath('data.status', 'refunded');

        $this->assertSame('5000.00', $this->balance($i));
        $this->assertSame(['domain', 'refund', 'domain', 'refund'], $this->ledger($i)->pluck('type')->all());
        $this->assertSame(['-1479.00', '1479.00', '-1479.00', '1479.00'], $this->ledger($i)->map(fn ($t) => (string) $t->amount)->all());
        $this->assertSame(2, $super->notifications()->count());
        $this->assertSame(0, Tenancy::as($i, fn () => InstitutionDomain::count()));

        // unreachable after the debit: 503 and the money is back
        $this->reg->answer = 'succeeded';
        $this->reg->downOnRegister = true;
        $this->buy($host, $admin, 'dpthree-c.com')->assertStatus(503)->assertJsonPath('error', 'domain_provider_unavailable');
        $this->assertSame('5000.00', $this->balance($i));
        $this->assertSame('refunded', $this->purchase('dpthree-c.com')->status);
    }

    public function test_a_pending_registration_is_polled_to_registered(): void
    {
        [$i, $admin, $host] = $this->school('dpfour');
        $this->reg->answer = 'in_progress';
        $this->buy($host, $admin, 'dpfour.com')->assertCreated()->assertJsonPath('data.status', 'pending');
        $this->sweep();
        $this->assertSame('pending', $this->purchase('dpfour.com')->status);
        $this->assertSame(0, Tenancy::as($i, fn () => InstitutionDomain::count()));

        $this->reg->regs['dpfour.com']['state'] = 'succeeded';
        $this->sweep();
        $p = $this->purchase('dpfour.com');
        $this->assertSame('registered', $p->status);
        $this->assertNotNull($p->institution_domain_id);
        $this->assertArrayHasKey('dpfour.com', $this->reg->cnames);
        $this->assertCount(1, $this->ledger($i));
    }

    public function test_the_renewal_is_paid_from_the_wallet_before_auto_renew_goes_on(): void
    {
        [$i, $admin, $host] = $this->school('dpfive');
        $this->buy($host, $admin, 'dpfive.com')->assertCreated();
        $exp = $this->purchase('dpfive.com')->expires_at->copy();

        $this->travelTo($exp->copy()->subDays(70));
        $this->sweep();
        $this->assertNull($this->purchase('dpfive.com')->renewal_notified_at);

        $this->travelTo($exp->copy()->subDays(59));
        $this->sweep();
        $this->assertNotNull($this->purchase('dpfive.com')->renewal_notified_at);
        $this->assertSame(1, $admin->notifications()->count());
        $this->assertFalse($this->reg->regs['dpfive.com']['auto_renew']);

        // the rate went up: the renewal is priced at the current rate (10.44 x 130 = 1357.2 -> 1358 + 200)
        PlatformSetting::write(DomainPurchaseService::SETTING, ['enabled' => true, 'usd_rate' => '130', 'fee' => '200']);
        $this->travelTo($exp->copy()->subDays(44));
        $this->sweep();
        $p = $this->purchase('dpfive.com');
        $this->assertNotNull($p->renewal_paid_at);
        $this->assertSame('1558.00', (string) $p->renewal_amount);
        $this->assertTrue($p->auto_renew);
        $this->assertTrue($this->reg->regs['dpfive.com']['auto_renew']);
        $this->assertSame([['dpfive.com', true]], array_values(array_filter($this->reg->autoRenewCalls, fn ($c) => $c[1])));
        $this->assertSame('1963.00', $this->balance($i));   // 5000 - 1479 - 1558

        $this->travel(1)->days();
        $this->sweep();   // paid once only
        $this->assertCount(2, $this->ledger($i));

        // Cloudflare renewed: the new date is stored, auto-renew off again, the cycle starts over
        $this->reg->regs['dpfive.com']['expires_at'] = $exp->copy()->addYear()->toIso8601String();
        $this->travel(1)->days();
        $this->sweep();
        $p = $this->purchase('dpfive.com');
        $this->assertSame($exp->copy()->addYear()->toDateString(), $p->expires_at->toDateString());
        $this->assertNull($p->renewal_paid_at);
        $this->assertNull($p->renewal_notified_at);
        $this->assertFalse($p->auto_renew);
        $this->assertFalse($this->reg->regs['dpfive.com']['auto_renew']);
    }

    public function test_an_unpaid_renewal_keeps_auto_renew_off_and_the_domain_expires(): void
    {
        [$i, $admin, $host] = $this->school('dpsix', '1479.00');
        $this->buy($host, $admin, 'dpsix.com')->assertCreated();
        $p = $this->purchase('dpsix.com');
        $exp = $p->expires_at->copy();
        Tenancy::as($i, fn () => InstitutionDomain::whereKey($p->institution_domain_id)->update(['status' => 'active']));

        foreach ([44, 40, 36] as $days) {
            $this->travelTo($exp->copy()->subDays($days));
            $this->sweep();
            $this->assertNull($this->purchase('dpsix.com')->renewal_paid_at);
        }
        $this->travelTo($exp->copy()->subDays(34));
        $this->sweep();
        $p = $this->purchase('dpsix.com');
        $this->assertNotNull($p->renewal_skipped_at);
        $this->assertFalse($this->reg->regs['dpsix.com']['auto_renew']);
        $this->assertSame([], array_filter($this->reg->autoRenewCalls, fn ($c) => $c[1]));

        // money arriving late does not restart the renewal
        $i->forceFill(['sms_balance' => '9000.00'])->save();
        $this->travel(1)->days();
        $this->sweep();
        $this->assertNull($this->purchase('dpsix.com')->renewal_paid_at);

        $this->travelTo($exp->copy()->addHour());
        $this->sweep();
        $this->assertSame('expired', $this->purchase('dpsix.com')->status);
        $this->assertSame('disabled', Tenancy::as($i, fn () => InstitutionDomain::findOrFail($p->institution_domain_id)->status));
        $this->assertSame('9000.00', $this->balance($i));
    }

    public function test_a_paid_renewal_that_cloudflare_did_not_do_is_refunded_at_expiry(): void
    {
        [$i, $admin, $host] = $this->school('dpseven');
        $this->buy($host, $admin, 'dpseven.com')->assertCreated();
        $exp = $this->purchase('dpseven.com')->expires_at->copy();
        $this->travelTo($exp->copy()->subDays(44));
        $this->sweep();
        $this->assertSame('2042.00', $this->balance($i));
        $this->travelTo($exp->copy()->addHour());
        $this->sweep();
        $this->assertSame('expired', $this->purchase('dpseven.com')->status);
        $this->assertSame('3521.00', $this->balance($i));
        $this->assertSame(['domain', 'domain', 'refund'], $this->ledger($i)->pluck('type')->all());
    }

    public function test_a_stray_auto_renew_is_switched_off_and_the_super_admin_told(): void
    {
        [, $admin, $host] = $this->school('dpeight');
        $super = $this->makeUser(null, 'super_admin');
        $this->buy($host, $admin, 'dpeight.com')->assertCreated();
        $this->reg->regs['dpeight.com']['auto_renew'] = true;   // someone switched it on in the Cloudflare dashboard
        $this->travel(1)->days();
        $this->sweep();
        $this->assertFalse($this->reg->regs['dpeight.com']['auto_renew']);
        $this->assertSame(1, $super->notifications()->count());
    }

    public function test_removing_a_bought_domain_stops_its_renewal_without_a_refund(): void
    {
        [$i, $admin, $host] = $this->school('dpnine');
        $this->buy($host, $admin, 'dpnine.com')->assertCreated();
        $p = $this->purchase('dpnine.com');
        $this->api('DELETE', $host, "admin/domains/{$p->institution_domain_id}", $admin)->assertOk();
        $p = $this->purchase('dpnine.com');
        $this->assertSame('registered', $p->status);
        $this->assertSame(DomainPurchaseService::REMOVED, $p->failure_reason);
        $this->assertNotNull($p->renewal_skipped_at);
        $this->assertNull($p->institution_domain_id);
        $this->assertSame('3521.00', $this->balance($i));

        $this->travelTo($p->expires_at->copy()->subDays(44));
        $this->sweep();   // never re-attached, never paid
        $this->assertSame(0, Tenancy::as($i, fn () => InstitutionDomain::count()));
        $this->assertCount(1, $this->ledger($i));
    }

    public function test_buying_is_off_until_the_super_admin_sets_it_and_needs_custom_domain(): void
    {
        [, $admin, $host] = $this->school('dpten');
        $super = $this->makeUser(null, 'super_admin');
        $central = 'admin.' . config('tenancy.base_domain');

        $this->api('PUT', $central, 'super/domain-purchase-settings', $super, ['enabled' => true, 'usd_rate' => null, 'fee' => '100'])->assertStatus(422);
        $this->api('PUT', $central, 'super/domain-purchase-settings', $super, ['enabled' => true, 'usd_rate' => '0', 'fee' => '100'])->assertStatus(422);
        $this->api('PUT', $central, 'super/domain-purchase-settings', $super, ['enabled' => false, 'usd_rate' => '121.12345', 'fee' => '100'])->assertStatus(422);
        $this->api('PUT', $central, 'super/domain-purchase-settings', $super, ['enabled' => false, 'usd_rate' => '121.5', 'fee' => '100.5'])->assertOk()
            ->assertJsonPath('data.enabled', false)->assertJsonPath('data.usd_rate', '121.5')->assertJsonPath('data.fee', '100.50');
        $this->api('GET', $central, 'super/domain-purchase-settings', $super)->assertOk()->assertJsonPath('data.fee', '100.50');
        $this->api('PUT', $central, 'super/domain-purchase-settings', $admin, ['enabled' => true, 'usd_rate' => '1', 'fee' => '1'])->assertStatus(403);

        $this->api('POST', $host, 'admin/domain-purchases/check', $admin, ['domain' => 'dpten.com'])->assertStatus(422)->assertJsonPath('error', 'domain_purchase_off');
        $this->buy($host, $admin, 'dpten.com')->assertStatus(422)->assertJsonPath('error', 'domain_purchase_off');
        $this->api('GET', $host, 'admin/domain-purchases', $admin)->assertOk()->assertJsonPath('meta.enabled', false);
        $this->assertSame([], $this->reg->registered);

        [, $offAdmin, $offHost] = $this->school('dpoff', '5000.00', false);
        $this->api('GET', $offHost, 'admin/domain-purchases', $offAdmin)->assertStatus(403)->assertJsonPath('error', 'feature_not_available');
        $this->api('POST', $offHost, 'admin/domain-purchases/check', $offAdmin, ['domain' => 'dpoff.com'])->assertStatus(403);
    }

    public function test_other_institutions_purchases_are_never_visible(): void
    {
        [, $a, $aHost] = $this->school('dpa');
        [$j, $b, $bHost] = $this->school('dpb');
        $super = $this->makeUser(null, 'super_admin');
        $this->buy($aHost, $a, 'dpa-only.com')->assertCreated();
        $this->api('GET', $bHost, 'admin/domain-purchases', $b)->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame(0, Tenancy::as($j, fn () => DomainPurchase::count()));
        $this->buy($bHost, $b, 'dpa-only.com')->assertStatus(422);   // taken (D270 check) - nothing registered twice
        $this->assertSame(['dpa-only.com'], $this->reg->registered);

        $list = $this->api('GET', 'admin.' . config('tenancy.base_domain'), 'super/domain-purchases', $super)->assertOk();
        $list->assertJsonCount(1, 'data')->assertJsonPath('data.0.institution.slug', 'dpa')->assertJsonPath('data.0.usd_price', '10.44');
    }
}
