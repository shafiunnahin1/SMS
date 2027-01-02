<?php

namespace App\Http\Requests\Exams;

use App\Support\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// POST /exams, PUT /exams/{id} (admin). The program / batch are fixed after creation (the exam's subjects and marks hang on
// them); status 'published' only through POST /exams/{id}/publish.
class ExamRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        $tenant = Tenancy::current()->id;
        $creating = $this->isMethod('post');
        return [
            // a part of the exam may be saved alone (the admit card page); what is sent may not be emptied
            'name'          => ($creating ? '' : 'sometimes|') . 'required|string|max:100',
            // D297 (2)(3) EXG.1: the exam group (fixed after creation), the exam's own time and the subjects chosen at creation (default: all)
            'exam_group_id' => $creating ? ['nullable', 'integer', Rule::exists('exam_groups', 'id')->where('institution_id', $tenant)] : 'prohibited',
            'start_time'    => 'nullable|date_format:H:i',
            'end_time'      => 'nullable|date_format:H:i|after:start_time',
            'subject_ids'   => $creating ? 'sometimes|array|min:1|max:40' : 'prohibited',
            'subject_ids.*' => ['integer', 'distinct', Rule::exists('subjects', 'id')->where('institution_id', $tenant)->where('program_id', (int) $this->input('program_id'))],
            'program_id'    => $creating ? ['required', 'integer', Rule::exists('programs', 'id')->where('institution_id', $tenant)] : 'prohibited',
            'batch_id'      => $creating ? ['nullable', 'integer', Rule::exists('batches', 'id')->where('institution_id', $tenant)->where('program_id', (int) $this->input('program_id'))] : 'prohibited',
            // D397 (2) BRD.2: whose students sit it (school and college); ExamYears checks that the class has it. Changed later with PUT /exams/batches
            'academic_year_id' => $creating ? ['sometimes', 'integer', Rule::exists('academic_years', 'id')->where('institution_id', $tenant)] : 'prohibited',
            'exam_type'     => 'sometimes|in:term,class_test,weekly,model_test,admission',
            'academic_year' => ($creating ? '' : 'sometimes|') . 'required|integer|min:2000|max:2100',
            'start_date'    => 'nullable|date',
            'end_date'      => 'nullable|date|after_or_equal:start_date',
            'status'        => $creating ? 'prohibited' : 'sometimes|in:upcoming,ongoing,completed',
            // D193 ADM.1: the admit-card settings (advanced-features.md section 7)
            'admit_card_available'    => 'sometimes|boolean',
            'admit_card_from'         => 'nullable|date',
            'exam_center'             => 'nullable|string|max:150',
            'admit_card_instructions' => 'nullable|string|max:2000',
        ];
    }
}
