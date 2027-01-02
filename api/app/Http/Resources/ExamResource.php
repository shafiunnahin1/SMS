<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class ExamResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'exam_type' => $this->exam_type, 'academic_year' => (int) $this->academic_year,
            'program' => $this->program ? ['id' => $this->program->id, 'name' => $this->program->name] : null,
            'batch' => $this->batch ? ['id' => $this->batch->id, 'name' => $this->batch->name, ...\App\Support\SectionName::shown($this->batch)] : null,
            'exam_group_id' => $this->exam_group_id, 'group' => $this->exam_group_id && $this->relationLoaded('group') && $this->group ? ['id' => $this->group->id, 'name' => $this->group->name] : null,   // D297
            'students_year' => $this->relationLoaded('studentsYear') ? app(\App\Services\Exams\ExamYears::class)->shown($this->resource) : null,   // D397 BRD.2
            'start_time' => $this->start_time ? substr($this->start_time, 0, 5) : null, 'end_time' => $this->end_time ? substr($this->end_time, 0, 5) : null,
            'start_date' => $this->start_date?->toDateString(), 'end_date' => $this->end_date?->toDateString(), 'status' => $this->status,
            'subjects_count' => $this->whenCounted('subjects'), 'has_results' => (bool) ($this->results_exists ?? false),
            // D193 ADM.1: the admit-card settings
            'admit_card_available' => (bool) $this->admit_card_available, 'admit_card_from' => $this->admit_card_from?->toDateString(),
            'exam_center' => $this->exam_center, 'admit_card_instructions' => $this->admit_card_instructions,
        ];
    }
}
