<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D325 RCT.3: a cancelled (or corrected) receipt; its lines were taken back by a reversal receipt (the original rows never change, D32)
class FeeReceiptCancellation extends Model
{
    use BelongsToInstitution;

    public const UPDATED_AT = null;

    protected $fillable = ['institution_id', 'receipt_no', 'reversal_receipt_no', 'reason', 'new_receipt_no', 'cancelled_by'];
}
