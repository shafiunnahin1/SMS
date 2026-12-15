<?php

namespace App\Http\Requests\Exams;

use App\Support\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// D297 (1) EXG.1: POST /exam-groups, PUT /exam-groups/{id} - the name is free text; the classes are this institution's own
class ExamGroupRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        $tenant = Tenancy::current()->id;
        return [
            'name'          => 'required|string|max:100',
            'academic_year' => 'required|integer|min:2000|max:2100',
            'kind'          => ['sometimes', Rule::in(\App\Models\ExamGroup::KINDS)],   // D341 EXF.3: missing = main (new) / unchanged (edit)
            'note'          => 'nullable|string|max:255',
            'program_ids'   => 'sometimes|array|max:40',
            'program_ids.*' => ['integer', 'distinct', Rule::exists('programs', 'id')->where('institution_id', $tenant)],
        ];
    }
}
