<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

// Brand colours and mode; the menu style, pack, tokens and preset have their own endpoints (ThemeController)
class UpdateThemeRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'primary_color'   => ['sometimes', 'required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'secondary_color' => ['sometimes', 'required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'accent_color'    => ['sometimes', 'required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'theme_mode'      => ['sometimes', 'required', 'in:light,dark,auto'],
        ];
    }
}
