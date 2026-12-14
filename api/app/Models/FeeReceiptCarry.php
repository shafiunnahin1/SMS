<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D324 FEE.2: an earlier receipt's unpaid balance carried into a newer receipt (a new record; the receipts' rows are never edited, D32)
class FeeReceiptCarry extends Model
{
    use BelongsToInstitution;

    public const UPDATED_AT = null;

    protected $fillable = ['institution_id', 'student_id', 'from_receipt_no', 'to_receipt_no', 'amount'];

    protected $casts = ['amount' => 'decimal:2'];
}
