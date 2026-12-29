<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// D390 (3) GIFT.2: a gift coupon of the Super Admin (a platform row, as `Coupon`): money for the gift balance, not a discount
class WalletGiftCoupon extends Model
{
    const UPDATED_AT = null;
    protected $fillable = ['code', 'amount', 'max_redemptions', 'last_day', 'audience', 'note', 'stopped_at', 'created_by'];
    protected $casts = ['amount' => 'decimal:2', 'last_day' => 'date', 'stopped_at' => 'datetime', 'max_redemptions' => 'integer', 'redeemed_count' => 'integer'];
}
