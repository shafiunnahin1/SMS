<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D322 (6) ACC.7: one student / parent portal page's setting for the whole institution
class PortalPageSetting extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'portal', 'page_key', 'mode', 'updated_by'];
}
