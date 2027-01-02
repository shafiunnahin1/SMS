<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D312 DLG.1: one admin menu page granted to one teacher / accountant / staff member
class AdminPageGrant extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'user_id', 'page_key', 'access', 'granted_by'];   // D322 ACC.1: access view / edit
}
