<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class FeeCategory extends Model
{
    use BelongsToInstitution;

    public $timestamps = false;

    protected $fillable = [
        'institution_id',
        'name',
        'amount',
        'frequency',
        'applicable_to',
        'completes_admission',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'completes_admission' => 'boolean',
    ];
    public function payments() { return $this->hasMany(FeePayment::class); }
}
