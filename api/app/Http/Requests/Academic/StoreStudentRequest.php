<?php

namespace App\Http\Requests\Academic;

use App\Support\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// POST /students - the R1 admission form with the photo and the guardian's paper consent. student_id is generated when left out.
class StoreStudentRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    /** D315 (5)(6) SF.1: Bangla digits become English digits; a ticked "permanent address is the same" copies the present address */
    protected function prepareForValidation(): void
    {
        $this->merge(\App\Support\Digits::studentInput($this->all()));
    }

    public function rules(): array
    {
        $inst = Tenancy::current()->id;
        return [
            'name'           => 'required|string|max:100',
            'sibling_of'     => 'nullable|integer',                 // D318 UPC.1: admitting an elder student's younger sibling
            'sibling_index'  => 'nullable|integer|min:0|max:14|required_with:sibling_of',
            'name_alt'       => 'nullable|string|max:150',   // D214 MAD.3
            'student_id'     => ['nullable', 'string', 'regex:/^[0-9]{10}$/', Rule::unique('students', 'student_id')],   // D160: 10 digits, unique in the whole system
            'guardian_phone' => ['nullable', 'string', 'regex:/^(?:\+?88)?01[3-9]\d{8}$/'],   // D274 kept (owner 2026-12-13): optional when the institution admits
            'guardian_email' => 'nullable|email|max:150',
            'father_name'    => 'nullable|string|max:100',
            'mother_name'    => 'nullable|string|max:100',
            'gender'         => 'required|in:male,female,other',   // D315 (2)
            'religion'       => ['required', Rule::in(\App\Support\Religion::KEYS)],   // D314 keys; D315 (2) required
            'date_of_birth'  => 'nullable|date|before:today',
            'blood_group'    => 'nullable|string|max:5',   // D315 (1) SF.2: the one form sends it at admission too
            'address'        => 'nullable|string|max:500',
            'studying_at'    => 'nullable|string|max:150',
            'admission_date' => 'nullable|date',
            'batch_id'       => ['nullable', 'integer', Rule::exists('batches', 'id')->where('institution_id', $inst)],
            'roll_no'        => 'nullable|integer|min:1',
            'fee_override'   => 'nullable|numeric|min:0|max:9999999',
            'photo'          => 'nullable|image|mimes:jpeg,png,webp|max:' . \App\Support\ProfilePhoto::RULE_MAX,
            // privacy-and-consent.md section 3: the admission form's guardian consent (method `paper`, recorded by this admin)
            'permanent_same' => 'sometimes|boolean',   // D315 (6): copied in prepareForValidation, not stored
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
        ] + \App\Support\StudentAdmissionForm::rules();   // D315 (1) SF.2: the whole form at admission (D294 fields, all optional)
    }
}
