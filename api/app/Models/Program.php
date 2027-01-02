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
        // D397 BRD.1: a new class 9-12 of a school or college starts with its board stage; one chosen by hand stays
        static::creating(function ($m) {
            $stage = [9 => 'ssc_first', 10 => 'ssc_final', 11 => 'hsc_first', 12 => 'hsc_final'][(int) $m->numeric_name] ?? null;
            if ($stage && !$m->board_stage && in_array(\App\Support\Tenancy::current()?->institution_type, \App\Services\Academic\YearService::YEAR_TYPES, true)) $m->board_stage = $stage;
        });
        static::saved(fn ($m) => \App\Services\PublicSite\PublicSiteService::forget($m->institution_id));
        static::deleted(fn ($m) => \App\Services\PublicSite\PublicSiteService::forget($m->institution_id));
    }
}
