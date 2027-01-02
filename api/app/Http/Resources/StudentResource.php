<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Student - program/batch/roll are the primary-enrollment cache; `enrollments` lists every batch */
class StudentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'student_id'     => $this->student_id,
            'name'           => $this->user?->name,
            'name_alt'       => $this->user?->name_alt,   // D214 MAD.3
            'guardian_phone' => $this->guardian_phone,
            'father_name'    => $this->father_name,
            'mother_name'    => $this->mother_name,
            'gender'         => $this->gender,
            'date_of_birth'  => $this->date_of_birth?->toDateString(),
            'studying_at'    => $this->studying_at,
            'board_reg_no'   => $this->board_reg_no,
            'board_roll_no'  => $this->board_roll_no,
            'address'        => $this->address,
            'blood_group'    => $this->blood_group,
            'religion'       => $this->religion,
            'admission_date' => $this->admission_date?->toDateString(),
            'photo_url'      => \App\Support\StudentFiles::photoUrl($this->resource),   // 10-minute signed link, never a public url
            'status'         => $this->status,
            // D332 NYA.4: who referred the student (only the name; null = none)
            'referrer'       => $this->referred_by ? ['id' => (int) $this->referred_by, 'name' => \App\Models\User::whereKey($this->referred_by)->value('name')] : null,
            // D294 SAF.1: the admission form (income too: shown to whoever may see this profile)
            ...collect(\App\Support\StudentAdmissionForm::columns())->mapWithKeys(fn ($c) => [$c => $this->resource->{$c}])->all(),
            // D275 ADF.2: false while the admission waits for its fee (index preloads the two flags; elsewhere one query)
            'admission_complete' => isset($this->admission_pending)
                ? !($this->admission_pending && !$this->admission_active)
                : !app(\App\Services\Admission\AdmissionCompletionService::class)->incomplete($this->resource),
            'anonymized_at'  => $this->anonymized_at?->toIso8601String(),      // Step 8.1: personal data removed (D27)
            'roll_no'        => $this->roll_no,
            'session'        => \App\Support\SessionLabel::forStudent($this->resource),   // D349 YE.4: SSC/HSC session and examinee mark
            'program'        => $this->whenLoaded('program', fn () => $this->program ? ['id' => $this->program->id, 'name' => $this->program->name] : null),
            'batch'          => $this->whenLoaded('batch', fn () => $this->batch ? ['id' => $this->batch->id, 'name' => $this->batch->name, ...\App\Support\SectionName::shown($this->batch)]
                + ($this->batch->relationLoaded('academicYear') ? ['academic_year' => $this->batch->academicYear?->name] : [])
                + ($this->batch->relationLoaded('group') ? ['group' => $this->batch->group?->name] : []) : null),   // the group (science, business...) in the printed list   // D287 TSA.1: the year beside the class in lists
            'enrollments'    => $this->whenLoaded('activeEnrollments', fn () => $this->activeEnrollments->map(fn ($e) => [
                'id' => $e->id, 'batch' => ['id' => $e->batch_id, 'name' => $e->batch?->name, ...\App\Support\SectionName::shown((int) $e->batch_id, \App\Support\SectionName::sessionOf($e))], 'program' => ['id' => $e->program_id, 'name' => $e->program?->name],
                'roll_no' => $e->roll_no, 'is_primary' => (bool) $e->is_primary,
            ] + ($request->user()?->role === 'institution_staff' ? [] : ['fee_override' => $e->fee_override]))),   // D169 (3): never to staff
        ];
    }
}
