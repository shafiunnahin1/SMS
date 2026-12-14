<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D286 (3): successful students entered by the admin; D318 ACH.1: also a scholarship or SSC / HSC result, published without a
// required guardian consent (owner) - the consent is still recorded when given
class SiteAchiever extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'student_id', 'name', 'achievement', 'exam', 'scholarship_kind', 'gpa', 'grade', 'year', 'photo_path', 'consent_guardian', 'recorded_by', 'consent_at', 'sort_order', 'is_public'];
    protected $casts = ['is_public' => 'boolean', 'year' => 'integer', 'sort_order' => 'integer', 'consent_at' => 'datetime', 'gpa' => 'decimal:2'];
}
