<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class Subject extends Model
{
    use BelongsToInstitution;

    public $timestamps = false;

    protected $fillable = [
        'institution_id',
        'program_id',
        'group_id',   // D296 GRP.3
        'teacher_id',
        'name',
        'code',
        'full_marks',
        'pass_marks',
        'is_optional',
        'religion',   // D314
        'name_alt',
    ];

    protected $casts = [
        'is_optional' => 'boolean',
    ];

    public function program() { return $this->belongsTo(Program::class); }
    public function teacher() { return $this->belongsTo(Teacher::class); }
    public function groupLinks() { return $this->hasMany(SubjectGroup::class); }   // D308

    /** D308: the subject's groups; [] = common to every group */
    public function groupIds(): array
    {
        $ids = $this->groupLinks->pluck('group_id')->map(fn ($v) => (int) $v)->sort()->values()->all();
        return $ids ?: ($this->group_id ? [(int) $this->group_id] : []);   // a row written only through group_id still counts
    }

    /** D308: does a student of this group (null = no group) take this subject */
    public function forGroup(?int $groupId): bool
    {
        $ids = $this->groupIds();
        return !$ids || ($groupId !== null && in_array($groupId, $ids, true));
    }

    /** D308: set the groups ([] = every group); subjects.group_id keeps the single group, else NULL */
    public function syncGroups(array $groupIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $groupIds)));
        SubjectGroup::where('subject_id', $this->id)->whereNotIn('group_id', $ids ?: [0])->delete();
        foreach ($ids as $g) SubjectGroup::firstOrCreate(['subject_id' => $this->id, 'group_id' => $g]);
        $this->forceFill(['group_id' => count($ids) === 1 ? $ids[0] : null])->save();
        $this->unsetRelation('groupLinks');
    }
}
