<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// D390 (3) GIFT.3: an opening balance for new accounts (a platform row, as `WalletGiftCoupon`). `spent` and `given_count` are written
// only by WelcomeGift, on the locked row.
class WalletWelcomeOffer extends Model
{
    protected $fillable = ['audience', 'amount', 'first_day', 'last_day', 'budget', 'is_active', 'created_by'];
    protected $casts = ['amount' => 'decimal:2', 'budget' => 'decimal:2', 'spent' => 'decimal:2', 'first_day' => 'date', 'last_day' => 'date', 'is_active' => 'boolean', 'given_count' => 'integer'];
}
