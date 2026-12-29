<?php

namespace App\Services\Wallet;

use App\Models\{Institution, UserWallet, WalletGiftTransaction};
use App\Support\Money;

// D390 (2) GIFT.2: the gift balance beside the real one. It pays only for the question bank and module bills (QbPurchaseService, the
// student's question-bank order, SubscriptionBillingService) - nothing else calls take(). The caller holds the wallet's row
// (institutions, or user_wallets for a student) locked in its own transaction; every move is one append-only ledger row (D32).
class GiftWallet
{
    /** the gift part of a price: gift money goes first, the rest is real money (paisa) */
    public function part(Institution|UserWallet $wallet, int $price): int
    {
        return max(0, min($price, Money::toPaisa((string) $wallet->gift_balance)));
    }

    /** takes the gift part, as worked out by part() on the same locked row */
    public function take(Institution|UserWallet $wallet, int $paisa, string $reference, ?int $by): void
    {
        if ($paisa > 0) $this->move($wallet, 'purchase', -$paisa, $reference, $by);
    }

    public function add(Institution|UserWallet $wallet, string $type, int $paisa, string $reference, ?int $by): WalletGiftTransaction
    {
        return $this->move($wallet, $type, $paisa, $reference, $by);
    }

    /** each price's own gift part when several are paid together: by its share of the total, largest remainder first, so the parts add up exactly */
    public static function split(array $prices, int $gift): array
    {
        $total = array_sum($prices);
        if ($total === 0) return array_map(fn () => 0, $prices);
        $parts = array_map(fn ($p) => intdiv($p * $gift, $total), $prices);
        $rest = array_map(fn ($p) => ($p * $gift) % $total, $prices);
        arsort($rest);
        foreach (array_slice(array_keys($rest), 0, $gift - array_sum($parts)) as $k) $parts[$k]++;
        return $parts;
    }

    private function move(Institution|UserWallet $wallet, string $type, int $paisa, string $reference, ?int $by): WalletGiftTransaction
    {
        $balance = Money::toPaisa((string) $wallet->gift_balance) + $paisa;
        if ($balance < 0) throw new \LogicException('the gift balance cannot go below zero');
        $wallet->forceFill(['gift_balance' => Money::format($balance)])->save();
        return WalletGiftTransaction::create(['institution_id' => $wallet instanceof Institution ? $wallet->id : $wallet->institution_id, 'user_id' => $wallet instanceof Institution ? null : $wallet->user_id,
            'type' => $type, 'amount' => Money::format($paisa), 'balance_after' => Money::format($balance), 'reference' => $reference, 'created_by' => $by]);
    }
}
