<?php
namespace App\Support;

/** D294 SAF.1: the paper admission form's fields on the student profile. None is required; a filled field is type-checked. */
final class StudentAdmissionForm
{
    public const PHONE = 'regex:/^(?:\+?88)?01[3-9]\d{8}$/';
    public const ADDRESS_PARTS = ['house', 'area', 'village', 'union', 'upazila', 'district'];

    /** column => validation rules (all nullable) */
    public static function rules(): array
    {
        $rules = [
            'name_en' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', self::PHONE],
            'study_group' => ['nullable', 'string', 'max:50'],
            'marital_status' => ['nullable', 'in:unmarried,married'],
            'nationality' => ['nullable', 'string', 'max:50'],
            'board_results' => ['nullable', 'array:class5,class8,ssc'],
            'board_results.*' => ['nullable', 'string', 'max:50'],
            'father_name_en' => ['nullable', 'string', 'max:100'],
            'father_phone' => ['nullable', 'string', self::PHONE],
            'father_occupation' => ['nullable', 'string', 'max:100'],
            'father_monthly_income' => ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
            'mother_name_en' => ['nullable', 'string', 'max:100'],
            'mother_phone' => ['nullable', 'string', self::PHONE],
            'mother_occupation' => ['nullable', 'string', 'max:100'],
            'mother_monthly_income' => ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
            'guardian_type' => ['nullable', 'in:father,mother,other'],
            'guardian_name' => ['nullable', 'string', 'max:100'],
            'guardian_relation' => ['nullable', 'string', 'max:50'],
            'birth_order' => ['nullable', 'integer', 'min:1', 'max:30'],
            'siblings_total' => ['nullable', 'integer', 'min:0', 'max:30'],
            'siblings' => ['nullable', 'array:elder,younger'],
            'siblings.*' => ['nullable', 'array', 'max:15'],
            'siblings.*.*' => ['array:name,detail,institution,dob,class,admitted_student_id'],   // D318 UPC.1: a sibling's birth date and class
            'siblings.*.*.name' => ['nullable', 'string', 'max:100'],
            'siblings.*.*.detail' => ['nullable', 'string', 'max:100'],
            'siblings.*.*.institution' => ['nullable', 'string', 'max:150'],
            'siblings.*.*.dob' => ['nullable', 'date', 'before_or_equal:today'],
            'siblings.*.*.class' => ['nullable', 'string', 'max:30'],
            'siblings.*.*.admitted_student_id' => ['nullable', 'integer'],
            'desired_program' => ['nullable', 'string', 'max:1000'],
        ];
        foreach (['permanent_address', 'present_address'] as $a) {
            $rules[$a] = ['nullable', 'array:' . implode(',', self::ADDRESS_PARTS)];
            $rules["$a.*"] = ['nullable', 'string', 'max:100'];
        }
        return $rules;
    }

    /** the stored columns (top-level keys of rules) */
    public static function columns(): array
    {
        return array_values(array_filter(array_keys(self::rules()), fn ($k) => !str_contains($k, '.')));
    }

    public const JSON = ['board_results', 'permanent_address', 'present_address', 'siblings'];
}
