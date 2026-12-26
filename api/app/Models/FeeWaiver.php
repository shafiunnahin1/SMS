<?php

namespace App\Models;

use App\Exceptions\BusinessException;
use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D275 ADF.3 (docs/modules/fees-advanced.md "Admission fee and discounts (D275)" §3): a discount or a discount request.
// A row is never deleted (D32); a decision changes its status, and ending sets closed_at / valid_until.
class FeeWaiver extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'student_id', 'fee_category_id', 'waiver_type', 'waiver_amount', 'waiver_percentage', 'reason', 'status',
        'approved_by', 'approved_at', 'period', 'valid_from', 'valid_until', 'requested_by', 'rejection_reason', 'closed_at', 'closed_by'];
    protected $casts = ['waiver_amount' => 'decimal:2', 'waiver_percentage' => 'decimal:2', 'approved_at' => 'datetime', 'closed_at' => 'datetime',
        'valid_from' => 'date', 'valid_until' => 'date'];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new BusinessException('a discount is never deleted', 'forbidden', 403));
    }

    public function student()  { return $this->belongsTo(Student::class); }
    public function category() { return $this->belongsTo(FeeCategory::class, 'fee_category_id'); }
    public function giver()    { return $this->belongsTo(User::class, 'requested_by'); }   // D317 (H) WVR.1
}
