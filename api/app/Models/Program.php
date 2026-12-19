<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class Program extends Model
{
    use BelongsToInstitution;

    const UPDATED_AT = null;

    protected $fillable = [
        'institution_id',
        'name',
        'numeric_name',
        'code',
        'group_name',
        'has_groups',   // D296
        'board_stage',   // D349 YE.4
        'duration_months',
        'course_fee',
        'is_default',
        'is_active',
        'is_public',
        'public_description',
        'sort_order',
        'name_alt',
        'qb_class_level_id',
    ];

    protected $casts = [
        'course_fee' => 'decimal:2',
        'is_default' => 'boolean',
        'is_active' => 'boolean',
        'is_public' => 'boolean',
        'has_groups' => 'boolean',
    ];

    public function batches() { return $this->hasMany(Batch::class); }

    /** FIX.1 (owner 2026-12-15): the class order everywhere - the admin's own order first, then play, nursery, KG, then class 1, 2, ... by number, then name */
    public function scopeClassOrder($q)
    {
        return $q->orderBy('sort_order')
            ->orderByRaw("CASE WHEN numeric_name IS NOT NULL THEN 3 WHEN LOWER(name) LIKE '%play%' OR name LIKE '%প্লে%' THEN 0 WHEN LOWER(name) LIKE '%nursery%' OR name LIKE '%নার্সারি%' THEN 1 WHEN LOWER(name) LIKE '%kg%' OR LOWER(name) LIKE '%k.g%' OR name LIKE '%কেজি%' THEN 2 ELSE 4 END")
            ->orderBy('numeric_name')->orderBy('name');
    }

    // D202 PUB.2: the public site shows these; its cached payload is forgotten on every change
    protected static function booted(): void
    {
        static::saved(fn ($m) => \App\Services\PublicSite\PublicSiteService::forget($m->institution_id));
        static::deleted(fn ($m) => \App\Services\PublicSite\PublicSiteService::forget($m->institution_id));
    }
}
