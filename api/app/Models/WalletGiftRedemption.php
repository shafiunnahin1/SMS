<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D390 (3) GIFT.2: a gift coupon used by one wallet, once (unique on coupon + wallet_key); never deleted (D32)
class WalletGiftRedemption extends Model
{
    use BelongsToInstitution;

    const UPDATED_AT = null;
    protected $fillable = ['institution_id', 'wallet_gift_coupon_id', 'user_id', 'wallet_key', 'wallet_gift_transaction_id', 'redeemed_by'];
}
