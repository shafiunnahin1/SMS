<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

// D379 LGL.1: a TEXT column holds 65,535 bytes and a Bangla letter takes three, so 20,000 characters a language
class SaveLegalTextRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return ['bn' => [$this->isMethod('POST') ? 'required' : 'nullable', 'string', 'max:20000'], 'en' => ['nullable', 'string', 'max:20000']];
    }
}
