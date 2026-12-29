<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D387 QBL.1: a student's own named list of questions, seen by that student alone
class QbStudentList extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'student_user_id', 'name', 'is_favourite'];
    protected $casts = ['is_favourite' => 'boolean'];

    public function items() { return $this->hasMany(QbStudentListItem::class); }
}
