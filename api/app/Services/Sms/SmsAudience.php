<?php

namespace App\Services\Sms;

use App\Models\{Batch, Consent, Enrollment, Institution, Program, StaffMember, Student, Teacher, User};
use App\Services\FeeService;
use App\Support\{Examinees, Money, SmsTextCatalog, WholeClass};
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * D374 (5) CPL.2: who gets an SMS written for many - all guardians, a class, a section, guardians with dues, or the staff. One phone gets
 * one SMS: a guardian of three children is one recipient, with the three names in {student_name} and their dues together.
 */
class SmsAudience
{
    public const TYPES = ['all_parents', 'program', 'batch', 'dues', 'staff', 'examinees_ssc', 'examinees_hsc', 'examinees'];

    /** what the forms offer: the SSC and the HSC examinees (D397 BRD.3) each while there are any, and both together while there are both @return string[] */
    public static function offered(): array
    {
        $exams = Examinees::exams();
        return array_values(array_filter(self::TYPES, fn ($t) => match ($t) {
            'examinees' => count($exams) > 1,
            'examinees_ssc', 'examinees_hsc' => in_array(substr($t, 10), $exams, true),
            default => true,
        }));
    }

    private const STAFF_WORDS = ['date', 'institution', 'short_name'];

    public function __construct(private FeeService $fees) {}

    /** the words a text for this audience may use: nothing about a child for the staff, the amount only where dues are asked for @return string[] */
    public static function words(string $type): array
    {
        if ($type === 'staff') return self::STAFF_WORDS;
        return $type === 'dues' ? SmsTextCatalog::OWN_WORDS : array_values(array_diff(SmsTextCatalog::OWN_WORDS, ['due_amount']));
    }

    /**
     * @param  int[]  $seen  students whose family gets no SMS
     * @return array{to: array<string, string>, no_number: int, refused: int} phone => its text; people without a usable number; phones that switched SMS off
     */
    public function build(array $audience, string $body, Institution $i, string $locale, bool $askConsent = true, array $seen = []): array
    {
        $people = $audience['type'] === 'staff' ? $this->staff() : $this->guardians($audience);
        $byPhone = [];
        $noNumber = 0;
        foreach ($people as $p) {
            $phone = User::normalisePhone($p['phone']);
            if (!$phone || !preg_match('/^01[3-9]\d{8}$/', $phone)) { $noNumber++; continue; }
            $byPhone[$phone][] = $p;
        }
        // D377: a family that has seen the message in the app; one child is enough for the phone
        if ($seen) $byPhone = array_filter($byPhone, fn ($group) => !array_intersect(array_column($group, 'student_id'), $seen));
        $refused = 0;
        if ($askConsent) {
            $off = Consent::where('type', 'sms')->where('status', 'revoked')->whereNotNull('guardian_phone')->pluck('guardian_phone')->flip();
            $all = count($byPhone);
            $byPhone = array_filter($byPhone, fn ($phone) => !$off->has($phone), ARRAY_FILTER_USE_KEY);
            $refused = $all - count($byPhone);
        }
        $fixed = $this->fixed($i);
        $to = [];
        foreach ($byPhone as $phone => $group) {
            $join = fn (string $k) => implode(', ', array_unique(array_filter(array_column($group, $k))));
            $words = $fixed;
            foreach (['student_name', 'program', 'batch'] as $k) $words['{' . $k . '}'] = $join($k);
            $words['{guardian_name}'] = (array_values(array_filter(array_column($group, 'guardian_name')))[0] ?? null) ?: __('sms_campaigns.guardian', [], $locale);
            $words['{due_amount}'] = Money::format(array_sum(array_column($group, 'due')));
            $to[(string) $phone] = strtr($body, $words);
        }
        return ['to' => $to, 'no_number' => $noNumber, 'refused' => $refused];
    }

    private function fixed(Institution $i): array
    {
        return ['{institution}' => $i->name, '{short_name}' => ($i->settings ?? [])['sms_short_name'] ?? Str::limit($i->name, 30, ''), '{date}' => now()->format('d/m/Y')];
    }

    /** a text that names nobody (CPL.3) */
    public function fill(string $body, Institution $i): string { return strtr($body, $this->fixed($i)); }

    /** the same people's accounts, for the bell and push (CPL.3): the parents of the students, or the staff @return int[] */
    public function accounts(array $audience): array
    {
        if ($audience['type'] === 'staff') return $this->staff()->pluck('user_id')->filter()->values()->all();
        return Student::whereIn('id', $this->guardians($audience)->pluck('student_id'))->with('parents:id')->get(['id'])->flatMap(fn ($s) => $s->parents->modelKeys())->unique()->values()->all();
    }

    /** the audience in words, for the list and the report */
    public function label(array $audience): string
    {
        $names = match ($audience['type']) {
            'program' => Program::whereIn('id', $audience['ids'])->orderBy('id')->pluck('name')->all(),
            'batch' => Batch::with('program:id,name')->whereIn('id', $audience['ids'])->orderBy('id')->get()->map(fn ($b) => \App\Support\SectionName::applies() ? $b->label() : trim("{$b->program?->name} {$b->name}"))->all(),
            default => [],
        };
        return $names ? implode(', ', $names) : $this->name($audience['type']);
    }

    public function name(string $type): string
    {
        return __("sms_campaigns.audiences.{$type}", ['program' => term('program'), 'batch' => term('batch')]);
    }

    private function guardians(array $a): Collection
    {
        $rows = Enrollment::where('status', 'active')->when($a['type'] === 'batch', fn ($q) => $q->whereIn('batch_id', $a['ids']))
            ->when($a['type'] === 'program', fn ($q) => WholeClass::only($q->whereIn('program_id', $a['ids'])))            // D397 BRD.3: this year's students
            ->when(str_starts_with($a['type'], 'examinees'), fn ($q) => $q->whereKey(Examinees::all(substr($a['type'], 10) ?: null)->modelKeys()))
            ->when($a['type'] === 'students', fn ($q) => $q->whereIn('student_id', $a['ids']))      // D377: chosen ones, with their dues already worked out
            ->whereHas('student', fn ($q) => $q->where('status', 'active'))
            ->with(['student', 'student.user:id,name', 'batch:id,name', 'program:id,name'])->orderByDesc('is_primary')->orderBy('id')->get();
        return $rows->groupBy('student_id')->map(function ($places) use ($a) {
            $s = $places[0]->student;
            $due = $a['type'] === 'dues' ? $this->fees->dueLines($s)->sum(fn ($l) => Money::toPaisa($l['amount'])) : ($a['due'][$s->id] ?? 0);
            if ($a['type'] === 'dues' && $due <= 0) return null;
            return ['student_id' => $s->id, 'phone' => $s->guardian_phone, 'student_name' => $s->user?->name, 'guardian_name' => $s->guardian_name ?: $s->father_name ?: $s->mother_name, 'due' => $due,
                'program' => $places->pluck('program.name')->filter()->unique()->implode(', '), 'batch' => $places->map(fn ($e) => \App\Support\SectionName::sms($e->batch, false))->filter()->unique()->implode(', ')];
        })->filter()->values();
    }

    /** working teachers, office staff and everyone on the staff list */
    private function staff(): Collection
    {
        $users = User::inTenant()->where('is_active', true)->where(fn ($q) => $q->whereIn('role', ['accountant', 'institution_staff'])
            ->orWhereIn('id', Teacher::where('status', '!=', 'inactive')->whereNotNull('user_id')->pluck('user_id')))->get(['id', 'phone']);
        $members = StaffMember::where('status', '!=', 'inactive')->when($users->isNotEmpty(), fn ($q) => $q->where(fn ($w) => $w->whereNull('user_id')->orWhereNotIn('user_id', $users->pluck('id'))))->get(['id', 'user_id', 'phone']);
        return $users->map(fn ($u) => ['user_id' => $u->id, 'phone' => $u->phone, 'due' => 0])->toBase()->concat($members->map(fn ($m) => ['user_id' => $m->user_id, 'phone' => $m->phone, 'due' => 0]));
    }
}
