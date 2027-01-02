<?php

namespace App\Http\Requests\Academic;

use App\Support\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// PUT /students/{id}: the profile only. Program / batch / roll are enrollment data (POST /enrollments, PUT /enrollments/{id}) -
// students.program_id/batch_id/roll_no are a cache only EnrollmentService writes (academic-structure.md rule 2).
class UpdateStudentRequest extends FormRequest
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
        // D315 (2): an old student without gender or religion gets them the next time the form is saved
        $stored = \App\Models\Student::find((int) $this->route('id'));
        // a form save sends the name; a partial update (a status switch) is not a form save. Once given, it cannot be emptied.
        $needs = fn (string $f) => $stored && in_array($stored->{$f}, [null, ''], true) ? ['required_with:name', 'nullable'] : ['sometimes'];
        return [
            'name'           => 'sometimes|string|max:100',
            'name_alt'       => 'nullable|string|max:150',   // D214 MAD.3
            'student_id'     => ['prohibited'],   // D160: an ID never changes after it is given
            'guardian_phone' => ['sometimes', 'nullable', 'string', 'regex:/^(?:\+?88)?01[3-9]\d{8}$/'],
            'father_name'    => 'nullable|string|max:100',
            'mother_name'    => 'nullable|string|max:100',
            'gender'         => [...$needs('gender'), 'in:male,female,other'],   // D315 (2)
            'date_of_birth'  => 'nullable|date|before:today',
            'blood_group'    => 'nullable|string|max:5',
            'religion'       => [...$needs('religion'), Rule::in(\App\Support\Religion::KEYS)],   // D314
            'address'        => 'nullable|string|max:500',
            'studying_at'    => 'nullable|string|max:150',
            'board_reg_no'   => 'nullable|string|max:30',   // D295 (6): class 9-10 board registration
            'board_roll_no'  => 'nullable|string|max:30',
            'admission_date' => 'nullable|date',
            'status'         => 'sometimes|in:active,inactive',
            'photo'          => 'nullable|image|mimes:jpeg,png,webp|max:' . \App\Support\ProfilePhoto::RULE_MAX,
            'permanent_same' => 'sometimes|boolean',   // D315 (6): copied in prepareForValidation, not stored
        ] + \App\Support\StudentAdmissionForm::rules();   // D294 SAF.1
    }
}
