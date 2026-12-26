<?php

namespace App\Services\Notifications;

use App\Models\{AdminPageGrant, Student, User};
use App\Support\AdminPanel;
use Illuminate\Support\Collection;

// D365 PUSH.3: the people of the bound institution a message goes to, for the announcers (each holds the Bell as $this->bell)
trait FindsPeople
{
    private function students(?\Closure $of = null): Collection
    {
        $q = Student::active()->with('parents:id');
        return ($of ? $of($q) : $q)->get(['id', 'user_id', 'institution_id']);
    }

    /** @return int[] user ids of the students and their parents */
    public function families(Collection $students, bool $self = true, bool $parents = true): array
    {
        return $students->flatMap(fn ($s) => [...($self && $s->user_id ? [(int) $s->user_id] : []), ...($parents ? $s->parents->modelKeys() : [])])->unique()->values()->all();
    }

    /** one message about one student, to the student and the parents; `name` is always at hand */
    private function family(Student $s, string $type, string $text, array $vars, string $key, array $data = [], ?\DateTimeInterface $at = null): void
    {
        $s->loadMissing(['user:id,name', 'parents:id']);
        $this->bell->later($this->families(collect([$s])), $type, $text, ['name' => $this->name($s)] + $vars, $data + ['student_id' => $s->id], $key, $at);
    }

    private function name(?Student $s): string { return (string) ($s?->user?->name ?? $s?->student_id); }

    /** @return int[] */
    private function staff(array $roles): array { return User::inTenant()->where('is_active', true)->whereIn('role', $roles)->pluck('id')->all(); }

    /** @return int[] */
    private function admins(?int $but = null): array { return array_values(array_diff($this->staff(['admin']), [$but])); }

    /** @return int[] the admins and whoever holds the page (to edit, when something is to be decided there) */
    private function deciders(string $page, ?int $but, bool $edit = true): array
    {
        $granted = User::inTenant()->where('is_active', true)->whereIn('role', AdminPanel::ROLES)
            ->whereIn('id', AdminPageGrant::where('page_key', $page)->when($edit, fn ($q) => $q->where('access', 'edit'))->select('user_id'))->pluck('id')->all();
        return array_values(array_diff([...$this->staff(['admin']), ...$granted], [$but]));
    }

    /** @return array{0:int,1:\Carbon\CarbonInterface} the running ten minutes and when they are over */
    private function slot(): array
    {
        $len = 10 * 60;
        $slot = intdiv(now()->getTimestamp(), $len);
        return [$slot, now()->setTimestamp(($slot + 1) * $len)];
    }
}
