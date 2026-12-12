<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D286 (2): founders, managing committee and former teachers/staff shown on the public site
class SitePerson extends Model
{
    use BelongsToInstitution;

    protected $table = 'site_people';
    public const KINDS = ['founder', 'committee', 'former_staff'];
    protected $fillable = ['institution_id', 'kind', 'name', 'position', 'year_from', 'year_to', 'photo_path', 'bio', 'sort_order', 'consent_confirmed', 'is_public', 'created_by'];
    protected $casts = ['consent_confirmed' => 'boolean', 'is_public' => 'boolean', 'year_from' => 'integer', 'year_to' => 'integer', 'sort_order' => 'integer'];
}
