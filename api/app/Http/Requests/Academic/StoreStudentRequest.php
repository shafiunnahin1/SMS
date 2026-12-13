<?php

namespace App\Http\Requests\Academic;

use App\Support\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// POST /students - the R1 admission form with the photo and the guardian's paper consent. student_id is generated when left out.
class StoreStudentRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        $inst = Tenancy::current()->id;
        return [
            'name'           => 'required|string|max:100',
            'name_alt'       => 'nullable|string|max:150',   // D214 MAD.3
            'student_id'     => ['nullable', 'string', 'regex:/^[0-9]{10}$/', Rule::unique('students', 'student_id')],   // D160: 10 digits, unique in the whole system
            'guardian_phone' => ['nullable', 'string', 'regex:/^(?:\+?88)?01[3-9]\d{8}$/'],   // D274: optional, can be added later on the profile
            'guardian_email' => 'nullable|email|max:150',
            'father_name'    => 'nullable|string|max:100',
            'mother_name'    => 'nullable|string|max:100',
            'gender'         => 'nullable|in:male,female,other',
            'religion'       => ['nullable', Rule::in(\App\Support\Religion::KEYS)],   // D314
            'date_of_birth'  => 'nullable|date|before:today',
            'address'        => 'nullable|string|max:500',
            'studying_at'    => 'nullable|string|max:150',
            'admission_date' => 'nullable|date',
            'batch_id'       => ['nullable', 'integer', Rule::exists('batches', 'id')->where('institution_id', $inst)],
            'roll_no'        => 'nullable|integer|min:1',
            'fee_override'   => 'nullable|numeric|min:0|max:9999999',
            'photo'          => 'nullable|image|mimes:jpeg,png,webp|max:2048',
            // privacy-and-consent.md section 3: the admission form's guardian consent (method `paper`, recorded by this admin)
            'consent_data'   => 'sometimes|boolean',
            'consent_sms'    => 'sometimes|boolean',
            'consent_guardian_name' => 'nullable|string|max:100',
            // D275 ADF.3: discounts given with the admission (admin only, StudentController::store)
            'waivers'                   => 'nullable|array|max:10',
            'waivers.*.fee_category_id' => ['required', 'integer', 'distinct', Rule::exists('fee_categories', 'id')->where('institution_id', $inst)],
            'waivers.*.basis'           => 'required|in:amount,percent',
            'waivers.*.value'           => 'required|decimal:0,2|min:0.01|max:999999',
            'waivers.*.period'          => ['nullable', 'string', 'regex:/^(once|\d{4}|\d{4}-(0[1-9]|1[0-2]))$/'],
            'waivers.*.validity'        => 'nullable|in:year,until,always',
            'waivers.*.valid_until'     => 'nullable|date_format:Y-m-d',
        ];
    }
}
