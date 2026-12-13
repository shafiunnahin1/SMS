<?php

namespace App\Http\Requests\Academic;

use App\Support\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// POST /subjects, PUT /subjects/{id} - a subject belongs to one program (schema.sql `subjects`)
class SubjectRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        $inst = Tenancy::current()->id;
        $req = $this->isMethod('post') ? 'required' : 'sometimes';
        return [
            'program_id'  => [$req, 'integer', Rule::exists('programs', 'id')->where('institution_id', $inst)],
            'name'        => "{$req}|string|max:100",
            'name_alt'    => 'nullable|string|max:150',   // D214 MAD.3
            'code'        => 'nullable|string|max:20',
            'teacher_id'  => ['nullable', 'integer', Rule::exists('teachers', 'id')->where('institution_id', $inst)->whereNull('deleted_at')],
            'full_marks'  => 'sometimes|integer|min:1|max:1000',
            'pass_marks'  => 'sometimes|integer|min:0|lte:full_marks',
            'is_optional' => 'sometimes|boolean',
            'group_id'    => ['nullable', 'integer', Rule::exists('academic_groups', 'id')->where('institution_id', $inst)],   // D296 GRP.3: NULL = every group
        ];
    }

    /** D296 GRP.3: only a class with groups has group subjects */
    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            if (!$this->filled('group_id')) return;
            $programId = $this->input('program_id') ?? \App\Models\Subject::find($this->route('id'))?->program_id;
            if ($programId && !\App\Models\Program::whereKey($programId)->value('has_groups')) $v->errors()->add('group_id', __('messages.group_not_allowed'));
        });
    }
}
