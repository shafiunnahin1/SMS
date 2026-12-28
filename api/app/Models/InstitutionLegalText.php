<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D379 LGL.1: one language of the institution's privacy policy or terms of service; the draft never leaves the admin's page
class InstitutionLegalText extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'doc', 'locale', 'draft', 'published', 'published_at', 'published_by'];
    protected $casts = ['published_at' => 'datetime'];
    protected $hidden = ['draft'];

    public function publisher() { return $this->belongsTo(User::class, 'published_by'); }
}
