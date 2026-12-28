<?php

namespace App\Support;

/**
 * D382 / D384 QBSRC.1: the one place that says what a source row of a question (qb_question_occurrences) is: its source type, the name shown
 * and switched under the type, and whether that name is a test (selection) exam. The rules are SQL expressions, so the Super Admin's list, its
 * counts and the students' check all run the same one. The source rows themselves are never changed (D384 (4)).
 */
final class QbSource
{
    public const TYPES = ['board', 'school', 'college', 'madrasa', 'admission', 'model_test', 'book', 'other'];

    /** D384 (1): the source type, the first rule that fits. $t = the table or its alias */
    public static function typeSql(string $t = 'qb_question_occurrences'): string
    {
        $types = "'" . implode("','", self::TYPES) . "'";
        $filled = fn (string $c) => "TRIM(COALESCE({$t}.{$c}, '')) <> ''";
        return "(CASE WHEN LOWER(TRIM({$t}.note)) IN ({$types}) THEN LOWER(TRIM({$t}.note))"
            . " WHEN {$t}.exam_type REGEXP 'admission|ভর্তি' THEN 'admission'"
            . " WHEN {$filled('board')} THEN 'board'"
            . " WHEN {$t}.exam_type REGEXP 'model[[:space:]-]*test|মডেল' THEN 'model_test'"
            . " WHEN {$filled('institution_name')} THEN (CASE WHEN {$t}.institution_name REGEXP 'madras|মাদ্রাসা|মাদরাসা' THEN 'madrasa'"
            . " WHEN {$t}.institution_name REGEXP 'college|কলেজ' THEN 'college' ELSE 'school' END)"
            . " ELSE 'other' END)";
    }

    /** D384 (2): the name as written: the exam type, else the free text of the note without the part in brackets, else '' ("no name") */
    public static function labelSql(string $t = 'qb_question_occurrences'): string
    {
        $types = "'" . implode("','", self::TYPES) . "'";
        $clean = fn (string $x) => "TRIM(REGEXP_REPLACE({$x}, '[[:space:]]+', ' '))";
        $note = "(CASE WHEN LOWER(TRIM({$t}.note)) IN ({$types}) THEN '' ELSE REGEXP_REPLACE(COALESCE({$t}.note, ''), '[(][^)]*[)]|\\\\[[^\\\\]]*\\\\]', ' ') END)";
        return "COALESCE(NULLIF({$clean("COALESCE({$t}.exam_type, '')")}, ''), {$clean($note)})";
    }

    /** The name by which rows count as one: other spaces and other letter case are the same name (D382 (2)) */
    public static function nameSql(string $t = 'qb_question_occurrences'): string
    {
        return 'CONVERT(LOWER(' . self::labelSql($t) . ') USING utf8mb4) COLLATE utf8mb4_bin';
    }

    /** A name as nameSql() writes it */
    public static function key(?string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $name)));
    }

    /**
     * D382 (3): is this name a test (selection) exam? Not a pre-test, model, class or weekly test, nor a test paper or practice; "বহুনির্বাচনী"
     * (multiple choice) only sounds like one. In doubt it is not, and the Super Admin opens the name on the page.
     */
    public static function isSelectionTest(string $name): bool
    {
        $n = str_replace('বহুনির্বাচনী', ' ', self::key($name));
        if (preg_match('/প্রাক|মডেল|ক্লাস|শ্রেণি|সাপ্তাহিক|মাসিক|পাক্ষিক|অনুশীলন|প্রস্তুতি|পেপার|\b(?:pre|model|class|mock|unit|weekly|monthly|practice|paper|papers)\b|pretest/u', $n)) return false;
        return (bool) preg_match('/নির্বাচনী|নির্বাচনি|টেস্ট|\btest\b|\bselection\b/u', $n);
    }
}
