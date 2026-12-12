<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D286 (4): a parent's comment; shown publicly only after the admin approves, as "Guardian, <class>" - never the child's name
class SiteTestimonial extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'parent_user_id', 'student_id', 'class_label', 'comment', 'status', 'reviewed_by', 'reviewed_at'];
    protected $casts = ['reviewed_at' => 'datetime'];

    public function parent() { return $this->belongsTo(User::class, 'parent_user_id'); }
}
