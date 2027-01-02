<?php

namespace App\Imports;

use App\Models\{Batch, FeeCategory, Program, Student};

// D193 MIG.1: the names a file uses for a class, batch, fee head or student - an id or an exact name (the column collation ignores case); a name
// two rows share is ambiguous (null), never guessed.
final class Lookup
{
    private array $cache = [];

    public function program(string $v): ?Program
    {
        return $this->cache['p'][$v] ??= $this->one(Program::query(), $v);
    }

    public function batch(Program $p, string $v): ?Batch
    {
        return $this->cache['b'][$p->id][$v] ??= $this->one(Batch::where('program_id', $p->id), $v) ?? $this->shown($p, $v);
    }

    /** D401 (3): the name as a school sees it on the lists and sheets */
    private function shown(Program $p, string $v): ?Batch
    {
        $rows = Batch::where('program_id', $p->id)->get()->filter(fn ($b) => \App\Support\SectionName::matches($b, $v));
        return $rows->count() === 1 ? $rows->first() : null;
    }

    /** D224: a subject of the class, by id or exact name */
    public function subject(Program $p, string $v): ?\App\Models\Subject
    {
        return $this->cache['sub'][$p->id][$v] ??= $this->one(\App\Models\Subject::where('program_id', $p->id), $v);
    }

    public function category(string $v): ?FeeCategory
    {
        return $this->cache['c'][$v] ??= $this->one(FeeCategory::query(), $v);
    }

    public function student(string $code): ?Student
    {
        return $this->cache['s'][$code] ??= Student::with('primaryEnrollment')->where('student_id', trim($code))->first();
    }

    private function one($q, string $v)
    {
        $v = trim($v);
        if ($v === '') return null;
        if (ctype_digit($v) && ($row = (clone $q)->find((int) $v))) return $row;
        $rows = (clone $q)->where('name', $v)->limit(2)->get();
        return $rows->count() === 1 ? $rows->first() : null;
    }
}
