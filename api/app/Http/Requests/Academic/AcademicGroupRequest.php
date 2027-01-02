<?php

namespace App\Http\Requests\Academic;

use App\Models\AcademicGroup;
use App\Support\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// D296 (1): POST /academic-groups, PUT /academic-groups/{id}
class AcademicGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->route('id')) AcademicGroup::findOrFail($this->route('id'));   // another institution's group: 404 before any message
        return true;
    }

    public function rules(): array
    {
        $unique = Rule::unique('academic_groups', 'name')->where('institution_id', Tenancy::current()->id)->ignore($this->route('id'));
        return [
            'name'       => [$this->isMethod('post') ? 'required' : 'sometimes', 'string', 'max:60', $unique],
            'sort_order' => 'sometimes|integer|min:0|max:1000',
            'is_active'  => 'sometimes|boolean',
        ];
    }
}
