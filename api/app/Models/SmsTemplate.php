<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D374 (4) CPL.1: a reworded system SMS (is_system; only the languages that differ from today's text) or a text of the institution's own
class SmsTemplate extends Model
{
    use BelongsToInstitution;

    public $timestamps = false;

    protected $fillable = ['institution_id', 'code', 'name', 'category', 'body', 'is_system', 'is_active'];

    protected $casts = ['body' => 'array', 'is_system' => 'boolean', 'is_active' => 'boolean'];
}
