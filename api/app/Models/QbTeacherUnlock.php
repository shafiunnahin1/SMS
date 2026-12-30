<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D390 (4) TCH.2: what one self-registered teacher bought; it opens the answer and paper use for that teacher alone; never deleted (D32)
class QbTeacherUnlock extends Model
{
    use BelongsToInstitution;

    const UPDATED_AT = null;

    protected $fillable = ['institution_id', 'teacher_user_id', 'item_type', 'item_id', 'price', 'reason', 'qb_price_rule_id'];
    protected $casts = ['price' => 'decimal:2'];
}
