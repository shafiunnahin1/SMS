<?php

namespace App\Support;

// D315 (5) SF.1: numbers may be typed in Bangla (or Arabic-Indic) digits; they are stored in English digits.
final class Digits
{
    private const MAP = ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'];

    public static function english(mixed $v): mixed
    {
        return is_string($v) ? strtr($v, self::MAP) : $v;
    }

    /** the number fields of the student form (top level), plus nested ones handled by the caller */
    public const STUDENT_FIELDS = ['guardian_phone', 'phone', 'father_phone', 'mother_phone', 'father_monthly_income', 'mother_monthly_income',
        'birth_order', 'siblings_total', 'roll_no', 'board_reg_no', 'board_roll_no', 'student_id'];

    /** the request's number fields in English digits (D315 (5)) and the address copy rule (D315 (6)) */
    public static function studentInput(array $in): array
    {
        $out = [];
        foreach (self::STUDENT_FIELDS as $f) if (array_key_exists($f, $in)) $out[$f] = self::english($in[$f]);
        // D315 (6): "permanent address is the same" - the permanent address is a copy of the present one
        if (filter_var($in['permanent_same'] ?? false, FILTER_VALIDATE_BOOLEAN) && array_key_exists('present_address', $in)) $out['permanent_address'] = $in['present_address'];
        return $out;
    }
}
