<?php

namespace App\Http\Requests\Learner;

use App\Rules\PolicyPassword;
use Illuminate\Foundation\Http\FormRequest;

// D390 (4) TCH.1: name, the teacher's own Bangladeshi mobile, a password of the teacher policy, and the privacy/terms checkbox
class TeacherSignupRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:100',
            'phone' => ['required', 'string', 'regex:/^(\+?88)?01[3-9]\d{8}$/'],
            'password' => ['required', 'string', 'max:100', 'confirmed', new PolicyPassword('teacher', array_map(fn ($k) => $k === 'phone' ? \App\Models\User::normalisePhone((string) $this->string($k)) : (string) $this->string($k), ['name', 'phone']))],
            'accept_terms' => 'accepted',
        ];
    }
}
