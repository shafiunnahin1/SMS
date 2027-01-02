<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D296 (1): a class 9-12 group (বিজ্ঞান, ব্যবসায় শিক্ষা, মানবিক, or the institution's own)
class AcademicGroup extends Model
{
    use BelongsToInstitution;

    /** The defaults every institution starts with (code => Bangla name) */
    public const DEFAULTS = ['science' => 'বিজ্ঞান', 'business' => 'ব্যবসায় শিক্ষা', 'humanities' => 'মানবিক'];

    protected $fillable = ['institution_id', 'name', 'code', 'sort_order', 'is_active'];
    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    public function batches() { return $this->hasMany(Batch::class, 'group_id'); }
}
