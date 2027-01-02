<?php

namespace App\Services\Wallet;

use App\Exceptions\BusinessException;
use App\Models\{AuditLog, Coupon, Institution, Payment, User, UserWallet, WalletGiftCoupon, WalletGiftRedemption, WalletGiftTransaction};
use App\Support\{Digits, Money, Tenancy};
use Illuminate\Support\Facades\{DB, RateLimiter};

// D390 (3) GIFT.2: gift coupons. The Super Admin makes them; one wallet uses one coupon once, and the money goes to its gift balance.
// Five refused codes in a row make a person wait 15 minutes.
class GiftCoupons
{
    public const TRIES = 5;
    public const WAIT = 900;   // seconds
    public const LETTERS = 'BCDFGHJKMNPQRSTVWXYZ23456789';

    /** $student = whose wallet (a guardian's chosen child, the student, or D390 TCH.1 a self-registered teacher); null = the wallet of the bound institution */
    public function redeem(User $by, ?User $student, string $code): array
    {
        $key = "gift-coupon:{$by->id}";
        if (RateLimiter::tooManyAttempts($key, self::TRIES)) throw new BusinessException('too many wrong codes', 'gift_coupon_wait', 429, ['minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)]);
        try {
            $out = DB::transaction(fn () => $this->give($by, $student, strtoupper(preg_replace('/\s+/', '', Digits::english($code)))));
        } catch (BusinessException $e) {
            RateLimiter::hit($key, self::WAIT);
            throw $e;
        }
        RateLimiter::clear($key);
        return $out;
    }

    private function give(User $by, ?User $student, string $code): array
    {
        $institution = Tenancy::current();
        $c = WalletGiftCoupon::where('code', $code)->lockForUpdate()->first();   // the count and the once-for-each-wallet rule wait for each other here
        $no = fn (string $why) => new BusinessException($why, "gift_coupon_{$why}", 422);
        if (!$c) throw $no('unknown');
        if ($c->stopped_at) throw $no('stopped');
        if ($c->last_day->lt(today())) throw $no('expired');
        if (!in_array($c->audience, ['all', $student ? $student->role : 'institution'], true)) throw $no('not_for_you');
        $walletKey = $student ? "user:{$student->id}" : "institution:{$institution->id}";
        if (WalletGiftRedemption::where('wallet_gift_coupon_id', $c->id)->where('wallet_key', $walletKey)->exists()) throw $no('used');
        if ($c->redeemed_count >= $c->max_redemptions) throw $no('finished');

        if ($student) app(StudentWalletService::class)->wallet($student);
        $wallet = $student ? UserWallet::where('user_id', $student->id)->lockForUpdate()->firstOrFail() : Institution::whereKey($institution->id)->lockForUpdate()->firstOrFail();
        $txn = app(GiftWallet::class)->add($wallet, 'coupon', Money::toPaisa((string) $c->amount), "gift-coupon:{$c->id}", $by->id);
        WalletGiftRedemption::create(['wallet_gift_coupon_id' => $c->id, 'user_id' => $student?->id, 'wallet_key' => $walletKey, 'wallet_gift_transaction_id' => $txn->id, 'redeemed_by' => $by->id]);
        $c->increment('redeemed_count');
        AuditLog::record('wallet.gift_redeemed', $txn, ['coupon_id' => $c->id, 'wallet' => $student ? $student->role : 'institution']);
        return ['amount' => (string) $c->amount, 'gift_balance' => (string) $txn->balance_after];
    }

    /** a code nobody can guess (28^8), without vowels and look-alikes (0/O, 1/I/L), not used by a gift or a discount coupon */
    public static function newCode(): string
    {
        do {
            $code = '';
            for ($n = 0; $n < 8; $n++) $code .= self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
        } while (WalletGiftCoupon::where('code', $code)->exists() || Coupon::where('code', $code)->exists());
        return $code;
    }

    /** every coupon of the platform, and the gift money of all wallets apart from the real money: given, spent, still held */
    public function overview(): array
    {
        $sums = WalletGiftTransaction::anyInstitution()->selectRaw('type, SUM(amount) AS total')->groupBy('type')->pluck('total', 'type');
        $of = fn (string ...$types) => array_sum(array_map(fn ($t) => Money::toPaisa((string) ($sums[$t] ?? '0')), $types));
        $given = $of('coupon', 'welcome');
        $spent = -$of('purchase', 'refund');
        // module bills: the income is the real part only (D390 (2))
        $bills = Payment::anyInstitution()->where('status', 'completed')->selectRaw('SUM(amount) AS total, SUM(gift_amount) AS gift')->first();
        $billGift = Money::toPaisa((string) ($bills->gift ?? '0'));
        return ['coupons' => WalletGiftCoupon::orderByDesc('id')->limit(300)->get()->map(fn ($c) => self::row($c))->all(),
            'totals' => ['given' => Money::format($given), 'spent' => Money::format($spent), 'held' => Money::format($given - $spent),
                'bills_real' => Money::format(Money::toPaisa((string) ($bills->total ?? '0')) - $billGift), 'bills_gift' => Money::format($billGift)]];
    }

    public static function row(WalletGiftCoupon $c): array
    {
        $each = Money::toPaisa((string) $c->amount);
        return ['id' => $c->id, 'code' => $c->code, 'amount' => (string) $c->amount, 'max_redemptions' => $c->max_redemptions, 'redeemed_count' => (int) $c->redeemed_count, 'last_day' => $c->last_day->toDateString(),
            'audience' => $c->audience, 'note' => $c->note, 'given' => Money::format($each * (int) $c->redeemed_count), 'most' => Money::format($each * $c->max_redemptions),
            'state' => $c->stopped_at ? 'stopped' : ($c->last_day->lt(today()) ? 'expired' : ($c->redeemed_count >= $c->max_redemptions ? 'finished' : 'open'))];
    }
}
