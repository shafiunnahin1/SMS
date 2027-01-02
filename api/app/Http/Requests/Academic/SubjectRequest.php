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
            'religion'    => ['nullable', Rule::in(\App\Support\Religion::SUBJECT_KEYS)],   // D314: NULL = an ordinary subject
            'group_id'    => ['nullable', 'integer', Rule::exists('academic_groups', 'id')->where('institution_id', $inst)],   // D296 GRP.3: NULL = every group
            'group_ids'   => 'sometimes|array|max:20',   // D308: several groups; [] = every group
            'group_ids.*' => ['integer', 'distinct', Rule::exists('academic_groups', 'id')->where('institution_id', $inst)],
        ];
    }

    /** D308: the groups asked for (group_ids, or the single group_id of older clients); null = not sent, keep them */
    public function groupIds(): ?array
    {
        if ($this->has('group_ids')) return array_map('intval', (array) $this->input('group_ids', []));
        if ($this->exists('group_id')) return $this->filled('group_id') ? [(int) $this->input('group_id')] : [];
        return null;
    }

    /** D296 GRP.3: only a class with groups has group subjects */
    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            if (!$this->filled('group_id') && !$this->input('group_ids')) return;
            $programId = $this->input('program_id') ?? \App\Models\Subject::find($this->route('id'))?->program_id;
            if ($programId && !\App\Models\Program::whereKey($programId)->value('has_groups')) $v->errors()->add('group_id', __('messages.group_not_allowed'));
        });
    }
}
