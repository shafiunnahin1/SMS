<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D350 GDE.2: one user's "do not show this page's guide automatically" choice; deleting the row turns automatic showing back on
// (not a money row). Tenant scoped, one row per user and page.
class GuideDismissal extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['user_id', 'page_key', 'text_version'];
}
