<?php

namespace App\Http\Requests\Mobile;

use Illuminate\Foundation\Http\FormRequest;

// D273 RM.1: POST /api/mobile/v1/auth/login (mobile-app.md section 16). The tenant comes from the host, never from the body.
class MobileLoginRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'login' => 'required|string|max:191',
            'password' => 'required|string|max:191',
            'device_uuid' => 'required|uuid',
            'app_version' => ['required', 'string', 'max:20', 'regex:/^\d+(\.\d+){0,3}$/'],
            'platform' => 'sometimes|in:android,ios',
        ];
    }
}
