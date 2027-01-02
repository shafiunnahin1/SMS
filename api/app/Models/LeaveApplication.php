<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LeaveApplication extends Model
{
    use BelongsToInstitution, HasFactory;
    public $timestamps = false;
    protected $fillable = ['institution_id', 'user_id', 'staff_id', 'leave_type_id', 'from_date', 'to_date', 'total_days', 'reason', 'leave_address', 'status', 'approved_by'];
    protected $casts = ['from_date' => 'date', 'to_date' => 'date', 'total_days' => 'integer'];

    /** D366 (1): a draft, handed in or thrown away, is its applicant's alone */
    public function scopeForReviewers($q)
    {
        return $q->where('status', '!=', 'draft')->whereNotIn('id', AuditLog::where('institution_id', \App\Support\Tenancy::current()->id)
            ->where('model', 'LeaveApplication')->where('action', 'leave.draft_discarded')->select('model_id'));
    }

    public function user() { return $this->belongsTo(User::class); }
    public function staff() { return $this->belongsTo(StaffMember::class, 'staff_id')->withTrashed(); }
    public function type() { return $this->belongsTo(LeaveType::class, 'leave_type_id'); }
}
