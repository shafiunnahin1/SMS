<?php

namespace App\Services\Wallet;

use App\Models\{Institution, User, UserWallet, WalletGiftTransaction, WalletWelcomeOffer};
use App\Support\{Money, Tenancy};
use Illuminate\Support\Facades\DB;

// D390 (3) GIFT.3: the opening balance. An account made on a day of the offer gets it once in its life, into the gift balance: an
// institution when it is approved, a student at the first sign-in, a self-registered
// teacher as the account opens. A self-registered account's mobile gets it once, also when the
// account is gone. The offer goes off by itself when its budget cannot pay one more. A trouble here never stops a sign-in or an approval.
// The ledger row is the record; an audit row needs a signed-in person, and at a sign-in there is none yet.
class WelcomeGift
{
    /** after the approval is committed: its transaction must not depend on the gift */
    public function approved(Institution $i): void
    {
        DB::afterCommit(fn () => $this->give('institution', $i));
    }

    public function signedIn(User $u): void
    {
        // a teacher has a wallet, and so an opening balance, on the teachers host only (D390 (4) 3); it is given as the account opens (TCH.1)
        if ($u->role === 'student' || ($u->role === 'teacher' && Tenancy::current()?->institution_type === 'teachers')) $this->give($u->role, $u);
    }

    private function give(string $audience, Institution|User $owner): void
    {
        try {
            $day = $owner->created_at?->toDateString();
            if (!$day) return;
            $offer = WalletWelcomeOffer::where('audience', $audience)->where('is_active', true)->whereDate('first_day', '<=', $day)->whereDate('last_day', '>=', $day)->orderBy('id')->value('id');
            if ($offer) Tenancy::as($owner instanceof Institution ? $owner : Tenancy::current(), fn () => DB::transaction(fn () => $this->write($offer, $owner)));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function write(int $offerId, Institution|User $owner): void
    {
        $o = WalletWelcomeOffer::whereKey($offerId)->lockForUpdate()->first();   // two sign-ins at once, and the budget, wait for each other here
        $user = $owner instanceof User ? $owner : null;
        if (!$o?->is_active || WalletGiftTransaction::where('type', 'welcome')->where('user_id', $user?->id)->exists()) return;
        $mark = $user && in_array(Tenancy::current()->institution_type, ['learners', 'teachers'], true) ? $this->mobile($user) . ':' : '';
        if ($mark !== '' && WalletGiftTransaction::where('reference', 'like', "welcome:{$mark}%")->exists()) return;

        [$each, $budget, $spent] = [Money::toPaisa((string) $o->amount), Money::toPaisa((string) $o->budget), Money::toPaisa((string) $o->spent)];
        if ($spent + $each > $budget) {
            $o->update(['is_active' => false]);
            return;
        }
        if ($user) app(StudentWalletService::class)->wallet($user);
        $wallet = $user ? UserWallet::where('user_id', $user->id)->lockForUpdate()->firstOrFail() : Institution::whereKey($owner->id)->lockForUpdate()->firstOrFail();
        app(GiftWallet::class)->add($wallet, 'welcome', $each, "welcome:{$mark}{$o->id}", null);
        $o->forceFill(['spent' => Money::format($spent + $each), 'given_count' => $o->given_count + 1, 'is_active' => $spent + 2 * $each <= $budget])->save();
    }

    /** the mobile as a keyed hash: it tells that the number had its gift, never the number */
    private function mobile(User $u): string
    {
        return substr(hash_hmac('sha256', User::normalisePhone((string) $u->phone), config('app.key')), 0, 32);
    }

    public static function row(WalletWelcomeOffer $o): array
    {
        [$each, $budget, $spent] = [Money::toPaisa((string) $o->amount), Money::toPaisa((string) $o->budget), Money::toPaisa((string) $o->spent)];
        return ['id' => $o->id, 'audience' => $o->audience, 'amount' => (string) $o->amount, 'first_day' => $o->first_day->toDateString(), 'last_day' => $o->last_day->toDateString(),
            'budget' => (string) $o->budget, 'spent' => Money::format($spent), 'given_count' => (int) $o->given_count, 'most' => intdiv($budget, $each),
            'state' => $spent + $each > $budget ? 'finished' : (!$o->is_active ? 'off' : ($o->last_day->lt(today()) ? 'ended' : ($o->first_day->gt(today()) ? 'planned' : 'open')))];
    }
}
