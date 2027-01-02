<?php

namespace Tests\Feature\Wallet;

use App\Models\{Coupon, Expense, Institution, ModulePrice, Payment, QbPrice, QbQuestion, QbQuestionType, QbSubject, QbUnlock, QbWriterEarning, SmsCreditTransaction, Student, User, UserWallet, UserWalletTransaction, WalletGiftCoupon, WalletGiftRedemption, WalletGiftTransaction};
use App\Services\QuestionBank\QbReconcileService;
use App\Services\Wallet\GiftWallet;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D390 (2)(3) GIFT.2: gift money stands apart, pays first for questions and module bills only, gives the writer no share and is no
// income; a coupon is used once by a wallet, for whom it was made, until it is stopped, over or used up.
class GiftMoneyTest extends TestCase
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

    private function coupon(string $code, string $amount = '100', string $for = 'all', int $people = 5): int
    {
        return $this->api('POST', $this->central, 'super/wallet/gift-coupons', $this->super, ['code' => $code, 'amount' => $amount, 'max_redemptions' => $people, 'last_day' => today()->toDateString(), 'audience' => $for])->assertCreated()->json('data.id');
    }

    private function student(Institution $i, string $code): User
    {
        return Tenancy::as($i, function () use ($i, $code) {
            $u = User::create(['institution_id' => $i->id, 'name' => $code, 'username' => $code, 'password' => 'Secret@1234', 'role' => 'student', 'is_active' => true]);
            Student::create(['user_id' => $u->id, 'student_id' => $code, 'status' => 'active']);
            return $u;
        });
    }

    /** a published question of a writer at the given price; answers the question and the writer */
    private function question(string $audience, string $price): array
    {
        $writer = $this->makeUser(null, 'content_writer');
        $type = QbQuestionType::firstOrCreate(['slug' => 'short'], ['name_bn' => 'স', 'name_en' => 'Short', 'family' => 'short'])->id;
        QbPrice::firstOrCreate(['audience' => $audience, 'item_kind' => 'question_answer', 'qb_question_type_id' => $type], ['amount' => $price, 'effective_from' => now()->subDay(), 'created_by' => $this->super->id]);
        $q = QbQuestion::create(['qb_question_type_id' => $type, 'qb_subject_id' => QbSubject::firstOrCreate(['name_en' => 'Maths'], ['name_bn' => 'গণিত'])->id, 'question_text' => '2+2?', 'answer_text' => '4',
            'status' => 'published', 'created_by' => $writer->id, 'published_at' => now()]);
        $q->occurrences()->create(['board' => 'ঢাকা', 'year' => 2024]);
        return [$q, $writer];
    }

    private function gifts(Institution $i): array
    {
        return Tenancy::as($i, fn () => WalletGiftTransaction::orderBy('id')->get()->map(fn ($t) => [$t->type, (string) $t->amount, (string) $t->balance_after])->all());
    }

    public function test_a_coupon_goes_once_to_each_wallet_it_is_for(): void
    {
        $i = $this->makeInstitution('gifta');
        $host = $this->hostOf($i);
        [$admin, $s, $s2] = [$this->makeUser($i, 'admin'), $this->student($i, 'g1'), $this->student($i, 'g2')];
        $id = $this->coupon('Gift-100', '100', 'all', 2);
        $this->coupon('ONLY-STUDENT', '20', 'student');

        $this->assertSame(['100.00', '100.00'], array_values($this->api('POST', $host, 'student/wallet/gift-coupon', $s, ['code' => ' gift-১০০ '])->assertOk()->json('data')));
        $this->api('POST', $host, 'student/wallet/gift-coupon', $s, ['code' => 'GIFT-100'])->assertStatus(422)->assertJsonPath('error', 'gift_coupon_used');
        $this->api('POST', $host, 'wallet/gift-coupon', $admin, ['code' => 'ONLY-STUDENT'])->assertStatus(422)->assertJsonPath('error', 'gift_coupon_not_for_you');
        $this->api('POST', $host, 'wallet/gift-coupon', $admin, ['code' => 'GIFT-100'])->assertOk();
        $this->api('POST', $host, 'student/wallet/gift-coupon', $s2, ['code' => 'GIFT-100'])->assertStatus(422)->assertJsonPath('error', 'gift_coupon_finished');

        $this->assertSame(['0.00', '100.00'], [(string) $i->fresh()->sms_balance, (string) $i->fresh()->gift_balance]);
        $this->assertSame('100.00', $this->api('GET', $host, 'wallet/gift', $admin)->assertOk()->json('data.gift_balance'));
        $w = $this->api('GET', $host, 'student/wallet', $s)->json('data');
        $this->assertSame(['0.00', '100.00', 1, 0], [$w['balance'], $w['gift_balance'], count($w['gifts']), count($w['transactions'])]);
        $this->assertSame(0, Tenancy::as($i, fn () => Expense::count()), 'gift money is no expense');

        $page = $this->api('GET', $this->central, 'super/wallet/gift-coupons', $this->super)->assertOk()->json('data');
        $this->assertSame(['200.00', '0.00', '200.00'], [$page['totals']['given'], $page['totals']['spent'], $page['totals']['held']]);
        $row = collect($page['coupons'])->firstWhere('id', $id);
        $this->assertSame([2, '200.00', '200.00', 'finished'], [$row['redeemed_count'], $row['given'], $row['most'], $row['state']]);
    }

    public function test_a_stopped_or_past_coupon_gives_nothing_and_given_money_stays(): void
    {
        $i = $this->makeInstitution('giftb');
        $host = $this->hostOf($i);
        [$s, $s2] = [$this->student($i, 'g1'), $this->student($i, 'g2')];
        $id = $this->coupon('STOPME', '30');
        $this->api('POST', $host, 'student/wallet/gift-coupon', $s, ['code' => 'STOPME'])->assertOk();
        $this->api('POST', $this->central, "super/wallet/gift-coupons/{$id}/stop", $this->super)->assertOk()->assertJsonPath('data.state', 'stopped');
        $this->api('POST', $host, 'student/wallet/gift-coupon', $s2, ['code' => 'STOPME'])->assertStatus(422)->assertJsonPath('error', 'gift_coupon_stopped');
        $this->assertSame('30.00', $this->api('GET', $host, 'student/wallet', $s)->json('data.gift_balance'));

        $this->coupon('LASTDAY', '30');
        $this->travel(1)->days();
        $this->api('POST', $host, 'student/wallet/gift-coupon', $s2, ['code' => 'LASTDAY'])->assertStatus(422)->assertJsonPath('error', 'gift_coupon_expired');
    }

    public function test_wrong_codes_one_after_another_make_the_person_wait(): void
    {
        $this->travelTo(today()->setTime(10, 0));      // the coupon's last day is today: 16 minutes later must still be today
        $i = $this->makeInstitution('giftc');
        $host = $this->hostOf($i);
        $s = $this->student($i, 'g1');
        $this->coupon('RIGHT-ONE');
        foreach (range(1, 5) as $n) $this->api('POST', $host, 'student/wallet/gift-coupon', $s, ['code' => "WRONG{$n}"])->assertStatus(422)->assertJsonPath('error', 'gift_coupon_unknown');
        $this->api('POST', $host, 'student/wallet/gift-coupon', $s, ['code' => 'RIGHT-ONE'])->assertStatus(429)->assertJsonPath('error', 'gift_coupon_wait');
        $this->travel(16)->minutes();
        $this->api('POST', $host, 'student/wallet/gift-coupon', $s, ['code' => 'RIGHT-ONE'])->assertOk();
    }

    public function test_a_guardian_gives_it_to_the_chosen_child_only(): void
    {
        $i = $this->makeInstitution('giftd');
        $host = $this->hostOf($i);
        [$mine, $other] = [$this->student($i, 'g1'), $this->student($i, 'g2')];
        $parent = $this->makeUser($i, 'parent');
        [$mineId, $otherId] = Tenancy::as($i, function () use ($mine, $other, $parent) {
            $a = Student::where('user_id', $mine->id)->first();
            $a->parents()->attach($parent->id, ['institution_id' => $a->institution_id]);
            return [$a->id, Student::where('user_id', $other->id)->value('id')];
        });
        $this->coupon('CHILD', '50', 'student');
        $this->api('POST', $host, "parent/children/{$otherId}/gift-coupon", $parent, ['code' => 'CHILD'])->assertNotFound();
        $this->api('POST', $host, "parent/children/{$mineId}/gift-coupon", $parent, ['code' => 'CHILD'])->assertOk();
        $this->assertSame('50.00', $this->api('GET', $host, 'student/wallet', $mine)->json('data.gift_balance'));
        $this->assertSame([[$mine->id, $parent->id]], Tenancy::as($i, fn () => WalletGiftRedemption::get()->map(fn ($r) => [$r->user_id, $r->redeemed_by])->all()));
    }

    public function test_the_institution_pays_with_gift_money_first_and_the_writer_shares_the_real_part_only(): void
    {
        $i = $this->makeInstitution('gifte');
        $host = $this->hostOf($i);
        $admin = $this->makeUser($i, 'admin');
        [$q, $writer] = $this->question('institution', '10.00');
        [$q2, $writer2] = $this->question('institution', '10.00');
        $this->coupon('SIXTEEN', '16', 'institution');
        $this->api('POST', $host, 'wallet/gift-coupon', $admin, ['code' => 'SIXTEEN'])->assertOk();

        $this->api('POST', $host, 'question-bank/buy', $admin, ['item_type' => 'question', 'item_id' => $q->id])->assertCreated()->assertJsonPath('data.charged', '10.00')->assertJsonPath('data.gift_balance', '6.00');
        $this->assertSame([[['0.00', '0.00']], 0], [QbWriterEarning::get()->map(fn ($e) => [(string) $e->sale_amount, (string) $e->amount])->all(), Tenancy::as($i, fn () => SmsCreditTransaction::count())], 'all gift: the sale is counted, with no share, and no real money moves');
        $this->api('POST', $host, 'question-bank/buy', $admin, ['item_type' => 'question', 'item_id' => $q2->id])->assertStatus(402)->assertJsonPath('error', 'wallet_balance_too_low');
        $this->assertSame('6.00', (string) $i->fresh()->gift_balance, 'a refused purchase takes no gift money');

        $i->forceFill(['sms_balance' => '5.00'])->save();
        $this->api('POST', $host, 'question-bank/buy', $admin, ['item_type' => 'question', 'item_id' => $q2->id])->assertCreated()->assertJsonPath('data.balance', '1.00')->assertJsonPath('data.gift_balance', '0.00');
        $this->assertSame([[$writer->id, '0.00'], [$writer2->id, '4.00']], QbWriterEarning::get()->map(fn ($e) => [$e->writer_user_id, (string) $e->sale_amount])->all());
        $this->assertSame([['coupon', '16.00', '16.00'], ['purchase', '-10.00', '6.00'], ['purchase', '-6.00', '0.00']], $this->gifts($i));
        Tenancy::as($i, function () {
            $this->assertSame(['10.00', '10.00'], QbUnlock::pluck('price')->map(fn ($p) => (string) $p)->all());
            $this->assertSame(['-4.00'], SmsCreditTransaction::pluck('amount')->map(fn ($p) => (string) $p)->all());
        });
        $this->assertSame([], app(QbReconcileService::class)->run(), 'the nightly check agrees');
    }

    public function test_a_student_order_spreads_gift_money_over_its_items_to_the_last_paisa(): void
    {
        $i = $this->makeInstitution('giftf');
        $host = $this->hostOf($i);
        $s = $this->student($i, 'g1');
        $ids = array_map(fn () => $this->question('student', '3.33')[0]->id, range(1, 3));
        $this->coupon('FIVE', '5', 'student');
        $this->api('POST', $host, 'student/wallet/gift-coupon', $s, ['code' => 'FIVE'])->assertOk();
        $items = ['items' => array_map(fn ($id) => ['item_type' => 'question', 'item_id' => $id], $ids)];
        $this->api('POST', $host, 'student/qb/wallet-orders', $s, $items)->assertStatus(422)->assertJsonPath('error', 'wallet_insufficient');
        Tenancy::as($i, fn () => UserWallet::where('user_id', $s->id)->update(['balance' => '10.00']));
        $this->api('POST', $host, 'student/qb/wallet-orders', $s, $items)->assertOk()->assertJsonPath('data.amount', '9.99')->assertJsonPath('data.balance', '5.01')->assertJsonPath('data.gift_balance', '0.00');
        $this->assertSame('4.99', number_format(QbWriterEarning::sum('sale_amount'), 2));
        $this->assertSame(['-4.99'], Tenancy::as($i, fn () => UserWalletTransaction::where('type', 'purchase')->pluck('amount')->map(fn ($a) => (string) $a)->all()));
        $this->assertSame([], app(QbReconcileService::class)->run());
        $this->assertSame([[2, 2, 1], [0, 0], [100, 1]], [GiftWallet::split([3, 3, 3], 5), GiftWallet::split([0, 0], 0), GiftWallet::split([100, 1], 101)]);
    }

    public function test_a_module_bill_takes_gift_money_first_and_the_income_shows_it_apart(): void
    {
        ModulePrice::create(['module_key' => 'expenses', 'monthly_price' => '300', 'yearly_price' => '3000', 'effective_from' => now()->subDay()]);
        $i = $this->makeInstitution('giftg');
        $host = $this->hostOf($i);
        $admin = $this->makeUser($i, 'admin');
        $this->coupon('HUNDRED', '100', 'institution');
        $this->api('POST', $host, 'wallet/gift-coupon', $admin, ['code' => 'HUNDRED'])->assertOk();
        $body = ['items' => [['module_key' => 'expenses', 'billing_cycle' => 'monthly']]];
        $i->forceFill(['sms_balance' => '199.99'])->save();
        $this->api('POST', $host, 'subscription/pay-from-wallet', $admin, $body)->assertStatus(422)->assertJsonPath('error', 'wallet_insufficient');
        $i->fresh()->forceFill(['sms_balance' => '250'])->save();
        $this->api('POST', $host, 'subscription/pay-from-wallet', $admin, $body)->assertOk()->assertJsonPath('data.balance', '50.00')->assertJsonPath('data.gift_balance', '0.00');
        $this->assertSame([['300.00', '100.00']], Tenancy::as($i, fn () => Payment::get()->map(fn ($p) => [(string) $p->amount, (string) $p->gift_amount])->all()));
        $this->assertSame(['-200.00'], Tenancy::as($i, fn () => SmsCreditTransaction::where('type', 'subscription')->pluck('amount')->map(fn ($a) => (string) $a)->all()));
        $this->assertSame('100.00', $this->api('GET', $host, 'subscription/invoices', $admin)->json('data.0.gift_amount'));
        $t = $this->api('GET', $this->central, 'super/wallet/gift-coupons', $this->super)->json('data.totals');
        $this->assertSame(['200.00', '100.00', '100.00'], [$t['bills_real'], $t['bills_gift'], $t['spent']]);
    }

    public function test_a_coupon_needs_a_new_code_a_day_to_come_and_whole_numbers(): void
    {
        $ok = ['code' => 'NEWONE', 'amount' => '10', 'max_redemptions' => 3, 'last_day' => today()->toDateString(), 'audience' => 'all'];
        Coupon::create(['code' => 'DISCOUNT', 'type' => 'percent', 'value' => 10, 'status' => 'active', 'valid_from' => today()]);
        foreach ([['code' => 'DISCOUNT'], ['code' => 'a b'], ['amount' => '0'], ['amount' => '1.234'], ['max_redemptions' => 0], ['last_day' => today()->subDay()->toDateString()], ['audience' => 'parent']] as $bad) {
            $this->api('POST', $this->central, 'super/wallet/gift-coupons', $this->super, $bad + $ok)->assertStatus(422)->assertJsonValidationErrors(array_key_first($bad));
        }
        $this->assertSame(0, WalletGiftCoupon::count());
        $this->coupon('NEWONE');
        $this->api('POST', $this->central, 'super/wallet/gift-coupons', $this->super, $ok)->assertStatus(422)->assertJsonValidationErrors('code');
    }

    public function test_without_a_code_the_coupon_gets_one_of_its_own_that_works(): void
    {
        $body = ['amount' => '25', 'max_redemptions' => 3, 'last_day' => today()->toDateString(), 'audience' => 'all'];
        $codes = [];
        foreach ([[], ['code' => null], ['code' => '']] as $none) $codes[] = $this->api('POST', $this->central, 'super/wallet/gift-coupons', $this->super, $none + $body)->assertCreated()->json('data.code');
        $this->assertCount(3, array_unique($codes));
        foreach ($codes as $c) $this->assertMatchesRegularExpression('/^[BCDFGHJKMNPQRSTVWXYZ2-9]{8}$/', $c);
        $i = $this->makeInstitution('giftauto');
        $this->api('POST', $this->hostOf($i), 'student/wallet/gift-coupon', $this->student($i, 'AU-1'), ['code' => strtolower($codes[0])])->assertOk()->assertJsonPath('data.gift_balance', '25.00');
    }
}
