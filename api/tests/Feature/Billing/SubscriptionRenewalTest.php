<?php

namespace Tests\Feature\Billing;

use App\Models\{Institution, InstitutionModuleSubscription, ModulePrice, SmsCreditTransaction, SubscriptionInvoice, SubscriptionInvoiceLine, User};
use App\Services\Billing\{ModuleEntitlementService, SubscriptionRenewalService};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D320 BIL.1: due modules renew from the wallet once a day - one invoice, whole amount or nothing, switched off means nothing,
// no second charge the same day, a short wallet tells the admins once, a reminder 7 days before, other institutions untouched.
class SubscriptionRenewalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-02 10:00:00');
        foreach (['expenses' => ['300', '3000'], 'cashbook' => ['100', '1000']] as $k => [$m, $y]) {
            ModulePrice::create(['module_key' => $k, 'monthly_price' => $m, 'yearly_price' => $y, 'effective_from' => now()->subDay()]);
        }
    }

    /** a school on its trial (rows created now), with an admin and a wallet */
    private function school(string $slug, string $balance): array
    {
        $i = $this->makeInstitution($slug);
        $admin = $this->makeUser($i, 'admin');
        app(ModuleEntitlementService::class)->all($i);
        $i->forceFill(['sms_balance' => $balance])->save();
        return [$i->fresh(), $admin];
    }

    private function renew(Institution $i): string
    {
        return app(SubscriptionRenewalService::class)->run($i->fresh());
    }

    private function notes(User $admin, string $type): int
    {
        return $admin->notifications()->get()->filter(fn ($n) => ($n->data['type'] ?? null) === $type)->count();
    }

    public function test_renews_due_modules_in_one_invoice_and_never_twice(): void
    {
        [$i, $admin] = $this->school('renew-ok', '1000.00');
        [$other] = $this->school('renew-other', '1000.00');
        $this->assertSame('none', $this->renew($i));                                   // 30 days left: nothing due

        $this->travel(27)->days();                                                    // trial ends in 3 days
        $this->assertSame('renewed', $this->renew($i));
        $this->assertSame('600.00', (string) $i->fresh()->sms_balance);               // 300 + 100, whole amount once
        Tenancy::as($i, function () {
            $this->assertSame(1, SubscriptionInvoice::count());
            $inv = SubscriptionInvoice::first();
            $this->assertSame('400.00', (string) $inv->total);
            $this->assertEqualsCanonicalizing(['expenses', 'cashbook'], SubscriptionInvoiceLine::where('amount', '>', 0)->pluck('module_key')->all());
            $row = SmsCreditTransaction::where('type', 'subscription')->sole();
            $this->assertSame('-400.00', (string) $row->amount);
            $this->assertNull($row->created_by);                                     // taken by the system, not a person
            $this->assertSame('2027-01-02', InstitutionModuleSubscription::where('module_key', 'expenses')->value('current_period_end')->toDateString());
        });
        $this->assertSame('none', $this->renew($i));                                   // the same day again: nothing due
        $this->assertSame('600.00', (string) $i->fresh()->sms_balance);
        $this->assertSame('active', app(ModuleEntitlementService::class)->state($i->fresh(), 'expenses'));

        // the other institution is on the same trial dates but was never run: untouched
        $this->assertSame('1000.00', (string) $other->fresh()->sms_balance);
        Tenancy::as($other, fn () => $this->assertSame(0, SubscriptionInvoice::count()));
    }

    public function test_short_wallet_takes_nothing_and_tells_the_admins_once(): void
    {
        [$i, $admin] = $this->school('renew-short', '250.00');
        $this->travel(27)->days();
        $this->travel(1)->hours();
        $this->assertSame('short', $this->renew($i));
        $this->assertSame('250.00', (string) $i->fresh()->sms_balance);
        Tenancy::as($i, fn () => $this->assertSame(0, SubscriptionInvoice::count()));
        $this->assertSame(1, $this->notes($admin, 'subscription_renew_short'));

        $this->travel(1)->days();
        $this->assertSame('short', $this->renew($i));                                   // tried again, no second notice
        $this->assertSame(1, $this->notes($admin, 'subscription_renew_short'));

        $i->forceFill(['sms_balance' => '500.00'])->save();                          // topped up: the next run renews
        $this->travel(1)->days();
        $this->assertSame('renewed', $this->renew($i));
        $this->assertSame('100.00', (string) $i->fresh()->sms_balance);
    }

    public function test_switched_off_takes_nothing_and_grace_follows(): void
    {
        [$i, $admin] = $this->school('renew-off', '1000.00');
        $i->forceFill(['auto_renew' => false])->save();
        $this->travel(27)->days();
        $this->assertSame('off', $this->renew($i));
        $this->travel(5)->days();
        $this->assertSame('off', $this->renew($i));
        $this->assertSame('1000.00', (string) $i->fresh()->sms_balance);
        $this->assertSame('grace', app(ModuleEntitlementService::class)->state($i->fresh(), 'expenses'));
    }

    public function test_reminder_seven_days_before_and_the_daily_command_renews(): void
    {
        [$i, $admin] = $this->school('renew-remind', '1000.00');
        $this->travel(23)->days();
        $this->travel(1)->hours();                                                    // trial ends in 6 days 23 hours
        $this->assertSame('none', $this->renew($i));
        $this->assertSame(1, $this->notes($admin, 'subscription_renew_remind'));
        $this->travel(1)->days();
        $this->renew($i);
        $this->assertSame(1, $this->notes($admin, 'subscription_renew_remind'));     // once

        $this->travel(3)->days();
        $this->artisan('subscriptions:refresh')->assertSuccessful();
        $this->assertSame('600.00', (string) $i->fresh()->sms_balance);
    }

    public function test_a_failing_next_renewal_preview_does_not_break_the_subscription_page(): void
    {
        [$i, $admin] = $this->school('renew-preview-fails', '0.00');
        $this->mock(\App\Services\Billing\SubscriptionRenewalService::class, fn ($m) => $m->shouldReceive('next')->andThrow(new \RuntimeException('preview broke')));
        $d = $this->api('GET', $this->hostOf($i), 'subscription/modules', $admin)->assertOk()->json('data');
        $this->assertNull($d['next_renewal']);
        $this->assertNotEmpty($d['modules']);
    }

    public function test_admin_sees_the_next_renewal_and_switches_it_off(): void
    {
        [$i, $admin] = $this->school('renew-page', '1000.00');
        $host = $this->hostOf($i);
        $d = $this->api('GET', $host, 'subscription/modules', $admin)->assertOk()->json('data');
        $this->assertTrue($d['auto_renew']);
        $this->assertSame(['2026-11-29', '400.00'], [$d['next_renewal']['on'], $d['next_renewal']['total']]);   // trial ends 12-02, 3 days before
        $this->assertEqualsCanonicalizing(['expenses', 'cashbook'], array_values(array_intersect($d['next_renewal']['modules'], ['expenses', 'cashbook'])));

        $this->api('PUT', $host, 'subscription/auto-renew', $admin, ['auto_renew' => 'maybe'])->assertStatus(422);
        $this->api('PUT', $host, 'subscription/auto-renew', $this->makeUser($i, 'teacher'), ['auto_renew' => false])->assertStatus(403);
        $this->api('PUT', $host, 'subscription/auto-renew', $admin, ['auto_renew' => false])->assertOk()->assertJsonPath('data.auto_renew', false);
        $this->assertFalse($i->fresh()->auto_renew);
        $this->assertFalse($this->api('GET', $host, 'subscription/modules', $admin)->json('data.auto_renew'));
        [$other] = $this->school('renew-page-2', '0.00');
        $this->assertTrue($other->fresh()->auto_renew);                               // another institution keeps its own switch
    }
}
