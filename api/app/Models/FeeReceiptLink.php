<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D324 FEE.4: a receipt's unguessable QR link code (view-only receipt page without login)
class FeeReceiptLink extends Model
{
    use BelongsToInstitution;

    public const UPDATED_AT = null;

    protected $fillable = ['institution_id', 'receipt_no', 'code'];
}
