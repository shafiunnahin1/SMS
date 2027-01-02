<?php

namespace App\Http\Requests\Fees;

use App\Support\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// D275 ADF.3: POST /fees/waivers (admin gives; accountant / staff with staff.fee_waiver.request ask). Values are decimal (G9).
class FeeWaiverRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        $t = Tenancy::current()->id;
        return [
            'student_id'      => ['required', 'integer', Rule::exists('students', 'id')->where('institution_id', $t)->whereNull('deleted_at')],
            'fee_category_id' => ['required', 'integer', Rule::exists('fee_categories', 'id')->where('institution_id', $t)],
            'basis'           => 'required|in:amount,percent',
            'value'           => ['required', 'decimal:0,2', 'min:0.01', $this->input('basis') === 'percent' ? 'max:100' : 'max:999999'],
            'period'          => ['nullable', 'string', 'regex:/^(once|\d{4}|\d{4}-(0[1-9]|1[0-2]))$/'],
            'validity'        => 'nullable|in:year,until,always',
            'valid_until'     => 'required_if:validity,until|nullable|date_format:Y-m-d',
            'reason'          => 'nullable|string|max:500',
        ];
    }
}
