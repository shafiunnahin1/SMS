<?php

namespace App\Support;

use App\Models\{StaffMember, Teacher, User};

/** The names behind payee_type + payee_id on the pay lists: a list that says "Staff 2" cannot be checked. A person who has left keeps their name. */
final class PayeeNames
{
    /** @return array<string,string> "teacher:12" => name, "staff:7" => name */
    public static function of(iterable $rows): array
    {
        $ids = ['teacher' => [], 'staff' => []];
        foreach ($rows as $r) $ids[$r->payee_type][] = (int) $r->payee_id;
        $out = [];
        $teachers = Teacher::withTrashed()->whereIn('id', $ids['teacher'])->get(['id', 'user_id']);
        $users = User::inTenant()->whereIn('id', $teachers->pluck('user_id')->filter())->pluck('name', 'id');
        foreach ($teachers as $t) $out['teacher:'.$t->id] = (string) ($users[$t->user_id] ?? '');
        foreach (StaffMember::withTrashed()->whereIn('id', $ids['staff'])->get(['id', 'name']) as $s) $out['staff:'.$s->id] = $s->name;
        return $out;
    }

    /** puts payee_name on every row (a value for the answer only, never saved) and gives the rows back */
    public static function on(mixed $rows): mixed
    {
        $list = $rows instanceof \Illuminate\Contracts\Pagination\Paginator ? $rows->items() : $rows;
        $names = self::of($list);
        foreach ($list as $r) $r->setAttribute('payee_name', $names[$r->payee_type.':'.$r->payee_id] ?? null);
        return $rows;
    }
}
