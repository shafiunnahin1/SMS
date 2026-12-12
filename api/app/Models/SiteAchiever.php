<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D286 (3): successful students, entered by hand by the admin with the guardian's written photo/publishing consent
class SiteAchiever extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'student_id', 'name', 'achievement', 'year', 'photo_path', 'consent_guardian', 'recorded_by', 'consent_at', 'sort_order', 'is_public'];
    protected $casts = ['is_public' => 'boolean', 'year' => 'integer', 'sort_order' => 'integer', 'consent_at' => 'datetime'];
}
