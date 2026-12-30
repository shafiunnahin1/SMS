<?php

namespace App\Services\QuestionBank;

use App\Models\{QbTeacherUnlock, QbUnlock, User, UserWallet};
use App\Support\{Money, Tenancy};
use Illuminate\Database\Eloquent\Builder;

/**
 * Whose question bank it is: an institution's purchases open for all its teachers (D66); in the platform institution of
 * self-registered teachers each one has only what they bought themselves, paid from the own wallet (D390 (4) TCH.2).
 */
class QbOwned
{
    public static function alone(): bool
    {
        return Tenancy::current()?->institution_type === 'teachers';
    }

    /** the purchases this person may use */
    public static function query(User $user): Builder
    {
        return self::alone() ? QbTeacherUnlock::where('teacher_user_id', $user->id) : QbUnlock::query();
    }

    /** the ids among these that are bought */
    public static function ids(User $user, string $type, iterable $ids): array
    {
        return self::query($user)->where('item_type', $type)->whereIn('item_id', $ids)->pluck('item_id')->map(fn ($v) => (int) $v)->all();
    }

    /** the wallet that pays: its real and its gift balance */
    public static function balances(User $user): array
    {
        if (!self::alone()) {
            $i = Tenancy::current()->fresh();
            return ['balance' => Money::format(Money::toPaisa((string) $i->sms_balance)), 'gift_balance' => (string) $i->gift_balance];
        }
        $w = UserWallet::where('user_id', $user->id)->first();
        return ['balance' => (string) ($w->balance ?? '0.00'), 'gift_balance' => (string) ($w->gift_balance ?? '0.00')];
    }
}
