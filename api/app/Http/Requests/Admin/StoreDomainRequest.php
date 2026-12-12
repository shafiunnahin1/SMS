<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

// D270 CDM.1: POST /admin/domains { domain } - the full check (format, platform host, taken, limit) is DomainService::add
class StoreDomainRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return ['domain' => 'required|string|max:255'];
    }
}
