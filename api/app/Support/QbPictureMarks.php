<?php

namespace App\Support;

// D373 (QBZ.1): the way an imported question names a picture of its ZIP - [[image:name.png]] in any of its texts. One place knows
// which texts of a staged record (or of the editor body made from it, which has the same keys) can hold a picture.
final class QbPictureMarks
{
    public const MARK = '/\[\[\s*image\s*:\s*([^\[\]\r\n]{1,200}?)\s*\]\]/iu';
    private const ANY = '/\[\[\s*image\b/iu';                          // looks like a mark, also when it is written wrong
    private const ANSWER_TEXTS = ['answer_text', 'explanation_text', 'explanation', 'correction'];

    /** the name a picture is compared by: no folder, no upper/lower case, one form of the same letters (macOS writes them apart) */
    public static function key(string $name): string
    {
        $name = basename(str_replace('\\', '/', trim($name)));
        $name = \Normalizer::normalize($name, \Normalizer::FORM_C) ?: $name;
        return mb_strtolower($name);
    }

    /**
     * Every text of the question through $fn(text, path, allowed) -> text. `allowed` is false where the editor draws no picture:
     * a gap's answers, a matching's right side, table cells - those are compared or listed as plain words.
     */
    public static function walk(array $q, callable $fn): array
    {
        foreach (['question_text', 'answer_text', 'explanation_text'] as $k) if (is_string($q[$k] ?? null)) $q[$k] = $fn($q[$k], $k, true);
        foreach (['options' => ['content_text'], 'creative_parts' => ['question_text', 'answer_text'], 'stimuli' => ['content_text'], 'items' => ['prompt_text']] as $list => $keys) {
            foreach (is_array($q[$list] ?? null) ? $q[$list] : [] as $i => $row) {
                foreach ($keys as $k) if (is_string($row[$k] ?? null)) $q[$list][$i][$k] = $fn($row[$k], "{$list}.{$i}.{$k}", true);
                if ($list !== 'items') continue;
                foreach (['prompt_json', 'answer_json'] as $k) {
                    if (!is_array($row[$k] ?? null)) continue;
                    foreach ($row[$k] as $part => $value) {
                        $ok = $k === 'prompt_json' ? $part === 'options' : in_array($part, self::ANSWER_TEXTS, true);
                        $q[$list][$i][$k][$part] = self::deep($value, fn (string $t) => $fn($t, "{$list}.{$i}.{$k}.{$part}", $ok));
                    }
                }
            }
        }
        return $q;
    }

    private static function deep(mixed $v, callable $fn): mixed
    {
        if (is_string($v)) return $fn($v);
        return is_array($v) ? array_map(fn ($x) => self::deep($x, $fn), $v) : $v;
    }

    /** @return list<array{name:string, path:string, allowed:bool}> every picture named, in reading order; a wrongly written mark has the name '' */
    public static function named(array $q): array
    {
        $out = [];
        self::walk($q, function (string $text, string $path, bool $allowed) use (&$out) {
            if (!preg_match(self::ANY, $text)) return $text;
            $n = preg_match_all(self::MARK, $text, $m);
            foreach ($m[1] as $name) $out[] = ['name' => $name, 'path' => $path, 'allowed' => $allowed];
            if (preg_match_all(self::ANY, $text) > $n) $out[] = ['name' => '', 'path' => $path, 'allowed' => $allowed];
            return $text;
        });
        return $out;
    }
}
