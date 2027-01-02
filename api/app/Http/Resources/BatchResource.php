<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class BatchResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, ...\App\Support\SectionName::shown($this->resource), 'whole_class' => (bool) $this->whole_class, 'name_alt' => $this->name_alt, 'program_id' => $this->program_id,
            'group_id' => $this->group_id,   // D296
            'group' => $this->whenLoaded('group', fn () => $this->group ? ['id' => $this->group->id, 'name' => $this->group->name] : null),
            'label' => $this->when($this->relationLoaded('program'), fn () => $this->resource->label()),
            'program' => $this->whenLoaded('program', fn () => $this->program ? ['id' => $this->program->id, 'name' => $this->program->name] : null),
            'teacher_id' => $this->teacher_id,
            'teacher' => $this->whenLoaded('teacher', fn () => $this->teacher ? ['id' => $this->teacher->id, 'name' => $this->teacher->user?->name] : null),
            'academic_year_id' => $this->academic_year_id, 'start_date' => $this->start_date?->toDateString(), 'end_date' => $this->end_date?->toDateString(),
            'schedule' => $this->schedule, 'monthly_fee' => $this->monthly_fee, 'room' => $this->room, 'max_capacity' => $this->max_capacity,
            'status' => $this->status, 'shift' => $this->shift,
            'students_count' => $this->whenCounted('activeEnrollments'),
            'subject_teachers' => $this->whenLoaded('subjectTeachers', fn () => $this->subjectTeachers->map(fn ($bt) => [
                'subject_id' => $bt->subject_id, 'subject' => $bt->subject_id ? $bt->subject?->name : null,
                'teacher_id' => $bt->teacher_id, 'teacher' => $bt->teacher?->user?->name,
            ] + (in_array($request->user()?->role, ['admin', 'accountant'], true) ? ['pay_type' => $bt->pay_type, 'pay_rate' => (string) $bt->pay_rate] : []))->values()),   // D223: pay data (D33) for admin / accountant only
        ];
    }
}
