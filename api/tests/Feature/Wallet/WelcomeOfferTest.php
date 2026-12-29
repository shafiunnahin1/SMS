<?php

namespace Tests\Feature\Wallet;

use App\Models\{Institution, User, UserWallet, WalletGiftTransaction, WalletWelcomeOffer};
use App\Services\Auth\PrincipalProvisioningService;
use App\Services\Learner\LearnerRegistrationService;
use App\Services\Wallet\{GiftWallet, WelcomeGift};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D390 (3) GIFT.3: an account made on a day of the offer gets the opening balance once, as gift money - an institution at its approval,
// a student at the first sign-in; a self-registered mobile once ever; the offer ends with its budget; a sign-in never fails for it.
class WelcomeOfferTest extends TestCase
{
    use RefreshDatabase;

    private string $central;
    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->central = config('tenancy.central_domains')[0];
        $this->super = $this->makeUser(null, 'super_admin');
    }

    private function offer(array $more = []): array
    {
        return $more + ['audience' => 'student', 'amount' => '20', 'budget' => '50', 'first_day' => today()->toDateString(), 'last_day' => today()->addDays(2)->toDateString()];
    }

    private function make(array $more = []): int
    {
        return $this->api('POST', $this->central, 'super/wallet/welcome-offers', $this->super, $this->offer($more))->assertCreated()->json('data.id');
    }

    private function student(Institution $i, string $login, array $more = []): User
    {
        return User::create($more + ['institution_id' => $i->id, 'name' => $login, 'username' => $login, 'password' => 'Secret@1234', 'role' => 'student', 'is_active' => true]);
    }

    private function signIn(Institution $i, string $login)
    {
        return $this->api('POST', $this->hostOf($i), 'auth/login', null, ['login' => $login, 'password' => 'Secret@1234'])->assertOk();
    }

    private function gift(User $u): ?string { $v = UserWallet::anyInstitution()->where('user_id', $u->id)->value('gift_balance'); return $v === null ? null : (string) $v; }

    private function state(int $id): array { $r = collect($this->api('GET', $this->central, 'super/wallet/welcome-offers', $this->super)->assertOk()->json('data'))->firstWhere('id', $id); return [$r['state'], $r['spent'], $r['given_count']]; }

    public function test_new_students_get_it_once_at_sign_in_until_the_budget_is_used(): void
    {
        $i = $this->makeInstitution('welca');
        $old = $this->student($i, 'old1');
        $this->travel(1)->days();
        $id = $this->make();
        [$a, $b, $c] = [$this->student($i, 'new1'), $this->student($i, 'new2'), $this->student($i, 'new3')];
        $this->assertNull($this->gift($a), 'not before the first sign-in');
        foreach (['old1', 'new1', 'new1'] as $login) $this->signIn($i, $login);
        $this->assertSame([null, '20.00'], [$this->gift($old), $this->gift($a)]);
        $this->assertSame(['open', '20.00', 1], $this->state($id));
        $this->signIn($i, 'new2'); $this->signIn($i, 'new3');
        $this->assertSame(['20.00', null], [$this->gift($b), $this->gift($c)], 'the ৳10 left does not pay a third one');
        $this->assertSame(['finished', '40.00', 2], $this->state($id));
        $this->api('PATCH', $this->central, "super/wallet/welcome-offers/{$id}", $this->super, ['on' => true])->assertStatus(422)->assertJsonPath('error', 'welcome_offer_finished');
        $this->assertSame([['welcome', '20.00']], Tenancy::as($i, fn () => WalletGiftTransaction::where('user_id', $a->id)->get()->map(fn ($t) => [$t->type, (string) $t->amount])->all()));
        $this->assertSame('40.00', $this->api('GET', $this->central, 'super/wallet/gift-coupons', $this->super)->json('data.totals.given'));
    }

    public function test_the_phone_app_gives_it_too_and_an_offer_that_is_off_or_over_gives_nothing(): void
    {
        $i = $this->makeInstitution('welcb');
        $id = $this->make();
        $u = $this->student($i, 'app1');
        $this->api('PATCH', $this->central, "super/wallet/welcome-offers/{$id}", $this->super, ['on' => false])->assertOk()->assertJsonPath('data.state', 'off');
        $this->signIn($i, 'app1');
        $this->assertNull($this->gift($u));
        $this->api('PATCH', $this->central, "super/wallet/welcome-offers/{$id}", $this->super, ['on' => true])->assertOk();
        Tenancy::as($i, fn () => app(\App\Services\Mobile\MobileTokenService::class)->issue($u, request(), ['device_uuid' => 'd1', 'app_version' => '1.0.0']));
        $this->assertSame('20.00', $this->gift($u));
        $this->travel(3)->days();
        $late = $this->student($i, 'late1');
        $this->signIn($i, 'late1');
        $this->assertNull($this->gift($late));
        $this->assertSame('ended', $this->state($id)[0]);
    }

    public function test_a_self_registered_mobile_gets_it_once_even_with_a_second_account(): void
    {
        $this->make(['budget' => '500']);
        $home = LearnerRegistrationService::institution();
        $one = $this->student($home, 'l1', ['phone' => '01700000021', 'username' => null]);
        $this->signIn($home, '01700000021');
        $this->assertSame('20.00', $this->gift($one));
        $one->forceFill(['phone' => null, 'is_active' => false])->save();
        $two = $this->student($home, 'l2', ['phone' => '01700000021', 'username' => null]);
        $this->signIn($home, '01700000021');
        $this->assertNull($this->gift($two));
        $this->assertStringNotContainsString('01700000021', (string) Tenancy::as($home, fn () => WalletGiftTransaction::value('reference')));
    }

    public function test_an_institution_gets_it_when_it_is_approved(): void
    {
        $id = $this->make(['audience' => 'institution', 'amount' => '500', 'budget' => '5000']);
        $new = fn (string $slug, string $phone) => app(PrincipalProvisioningService::class)->provision(['name' => $slug, 'slug' => $slug, 'institution_type' => 'school'], ['name' => 'P', 'contact' => ['channel' => 'phone', 'value' => $phone]], $this->super)['institution_id'];
        $i = Institution::findOrFail($new('welcd', '01711111121'));
        $this->assertSame(['active', '0.00', '500.00'], [$i->status, (string) $i->sms_balance, (string) $i->gift_balance]);
        app(WelcomeGift::class)->approved($i);
        $this->assertSame('500.00', (string) $i->fresh()->gift_balance, 'once');
        $this->assertSame(['open', '500.00', 1], $this->state($id));
        $this->travel(3)->days();
        $this->assertSame('0.00', (string) Institution::findOrFail($new('welce', '01711111122'))->gift_balance);
    }

    public function test_a_trouble_with_the_gift_never_stops_a_sign_in(): void
    {
        $i = $this->makeInstitution('welcf');
        $id = $this->make();
        $u = $this->student($i, 'ok1');
        $this->mock(GiftWallet::class, fn ($m) => $m->shouldReceive('add')->andThrow(new \RuntimeException('x')));
        $this->signIn($i, 'ok1');
        $this->assertSame(['open', '0.00', 0], $this->state($id));
        $this->assertNull($this->gift($u), 'all or nothing');
    }

    public function test_an_offer_is_for_days_to_come_and_alone_in_its_days(): void
    {
        foreach ([['first_day' => today()->subDay()->toDateString()], ['last_day' => today()->subDay()->toDateString()], ['amount' => '0'], ['budget' => '19'], ['audience' => 'teacher']] as $bad) {
            $this->api('POST', $this->central, 'super/wallet/welcome-offers', $this->super, $this->offer($bad))->assertStatus(422)->assertJsonValidationErrors(array_key_first($bad));
        }
        $id = $this->make();
        $this->api('POST', $this->central, 'super/wallet/welcome-offers', $this->super, $this->offer(['first_day' => today()->addDays(2)->toDateString(), 'last_day' => today()->addDays(9)->toDateString()]))->assertStatus(422)->assertJsonPath('error', 'welcome_offer_overlap');
        $this->make(['audience' => 'institution']);
        $this->api('PATCH', $this->central, "super/wallet/welcome-offers/{$id}", $this->super, ['on' => false])->assertOk();
        $this->make();
        $this->api('PATCH', $this->central, "super/wallet/welcome-offers/{$id}", $this->super, ['on' => true])->assertStatus(422)->assertJsonPath('error', 'welcome_offer_overlap');
        $this->assertSame(3, WalletWelcomeOffer::count());
    }
}
