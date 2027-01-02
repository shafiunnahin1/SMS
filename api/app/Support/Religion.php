<?php

namespace App\Support;

// D314 REL.1: the religion keys of a student (students.religion) and of a religion subject (subjects.religion)
final class Religion
{
    public const KEYS = ['islam', 'hindu', 'buddhist', 'christian', 'other'];
    public const SUBJECT_KEYS = ['islam', 'hindu', 'buddhist', 'christian'];

    /** Unambiguous free text (case and spaces ignored) to a key; anything else = null (left as it was) */
    private const WORDS = [
        'islam' => ['ইসলাম', 'ইসলামধর্ম', 'মুসলিম', 'মুসলমান', 'islam', 'muslim'],
        'hindu' => ['হিন্দু', 'সনাতন', 'hindu'],
        'buddhist' => ['বৌদ্ধ', 'buddhist', 'buddhism'],
        'christian' => ['খ্রিষ্টান', 'খ্রিস্টান', 'christian'],
    ];

    public static function fromText(?string $text): ?string
    {
        if ($text === null) return null;
        $t = mb_strtolower(preg_replace('/\s+/u', '', $text));
        if (in_array($t, self::KEYS, true)) return $t;
        foreach (self::WORDS as $key => $words) if (in_array($t, $words, true)) return $key;
        return null;
    }

    /** Does a student of this religion take a subject of that religion (null subject religion = everyone) */
    public static function takes(?string $subjectReligion, ?string $studentReligion): bool
    {
        return $subjectReligion === null || $subjectReligion === $studentReligion;
    }
}
