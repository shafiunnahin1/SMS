<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D308 SGRP.1: one group of a subject; a subject without rows is common to every group
class SubjectGroup extends Model
{
    use BelongsToInstitution;

    public $timestamps = false;

    protected $fillable = ['institution_id', 'subject_id', 'group_id'];
}
