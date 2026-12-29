<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D390 (2) GIFT.2: one move of a wallet's gift money - append-only (D32); amount signed; user_id NULL = the institution's own wallet
class WalletGiftTransaction extends Model
{
    use BelongsToInstitution;

    const UPDATED_AT = null;
    protected $fillable = ['institution_id', 'user_id', 'type', 'amount', 'balance_after', 'reference', 'created_by'];
    protected $casts = ['amount' => 'decimal:2', 'balance_after' => 'decimal:2', 'created_at' => 'datetime'];
}
