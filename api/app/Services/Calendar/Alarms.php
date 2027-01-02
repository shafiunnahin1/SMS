<?php

namespace App\Services\Calendar;

use App\Jobs\SendAlarmsJob;
use App\Models\{Enrollment, Holiday, Institution, LeaveApplication, MobileDevice, StaffMember, Student, StudentLeaveRequest, User};
use App\Services\Presence\{PresencePeople, PresenceSettings};
use App\Services\Push\FcmClient;
use App\Support\{Tenancy, WeeklyHoliday};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{Cache, DB};

// D386 (4) WAKE.1: when the phone of a person rings in the morning. The app keeps the list and rings by itself; it holds moments only, no name.
// The person's choice is users.notification_preferences.alarm {on, minutes}, the institution's institutions.settings.alarm.enabled; both on at first.
class Alarms
{
    public const DAYS = 14;
    public const MINUTES = 30;
    public const MIN = 5;
    public const MAX = 180;
    public const LIMIT = 100;          // a push holds 4 KB
    private const WAIT = 60;           // seconds: several changes in a row are one new list

    public function __construct(private Hours $hours, private PresencePeople $people, private PresenceSettings $presence, private FcmClient $fcm) {}

    public function enabled(?Institution $i = null): bool { return (bool) data_get(($i ?? Tenancy::current())->settings, 'alarm.enabled', true); }

    /** @return array{on: bool, minutes: int} */
    public static function choice(User $u): array
    {
        $c = (array) (($u->notification_preferences ?? [])['alarm'] ?? []);
        return ['on' => (bool) ($c['on'] ?? true), 'minutes' => (int) ($c['minutes'] ?? self::MINUTES)];
    }

    /** what the person's own page shows; missing: why nothing rings though it is on */
    public function state(User $u): array
    {
        $who = $this->who($u);
        $times = $this->times($u, $who);
        return ['institution_on' => $this->enabled(), 'applies' => $who !== []] + self::choice($u) + ['min' => self::MIN, 'max' => self::MAX,
            'missing' => $who === [] ? null : (!$this->weeklySet() ? 'weekly' : ($this->noHours($who) ? 'hours' : null)), 'times' => $times];
    }

    /**
     * The moments of the next 14 days, each once. While nobody has entered the weekly holiday nothing rings: a wrong alarm on every Friday is worse.
     *
     * @return string[] with the offset of Dhaka
     */
    public function times(User $u, ?array $who = null): array
    {
        $choice = self::choice($u);
        if (!$u->is_active || !$choice['on'] || !$this->enabled() || !$this->weeklySet() || !($who ??= $this->who($u))) return [];
        $now = CarbonImmutable::now(PresencePeople::ZONE);
        $days = $this->schoolDays($now);
        $hours = $this->hours->all();
        $out = [];
        foreach ($who as $p) {
            foreach ($days as $date) {
                if (array_filter($p['leaves'], fn ($l) => $l[0] <= $date && $date <= $l[1]) || ($p['from'] && $date < $p['from']) || ($p['to'] && $date > $p['to'])) continue;
                foreach ($p['programs'] as $program) {
                    $start = $this->start($p['kind'], $date, $program, $hours);
                    $at = $start ? CarbonImmutable::parse("{$date} {$start}", PresencePeople::ZONE)->subMinutes($choice['minutes']) : null;
                    if ($at && $at->gt($now)) $out[$at->toIso8601String()] = true;
                }
            }
        }
        ksort($out);
        return array_slice(array_keys($out), 0, self::LIMIT);
    }

    private function start(string $kind, string $date, ?int $program, array $hours): ?string
    {
        return $this->hours->on($kind, $date, $program, $hours)['start'] ?? ($kind === 'student' ? null : $this->presence->start($kind));
    }

    private function noHours(array $who): bool
    {
        $hours = $this->hours->all();
        $now = CarbonImmutable::now(PresencePeople::ZONE);
        foreach ($who as $p) foreach ($p['programs'] as $program) for ($n = 0; $n < self::DAYS; $n++) if ($this->start($p['kind'], $now->addDays($n)->toDateString(), $program, $hours)) return false;
        return true;
    }

    private function weeklySet(): bool { return is_array(data_get(Tenancy::current()->settings, 'hr.weekly_holidays')); }

    /** @return string[] */
    private function schoolDays(CarbonImmutable $now): array
    {
        $all = array_map(fn ($n) => $now->addDays($n)->toDateString(), range(0, self::DAYS - 1));
        $off = Holiday::whereBetween('date', [$all[0], end($all)])->pluck('date')->map(fn ($d) => substr((string) $d, 0, 10))->flip();
        return array_values(array_filter($all, fn ($d) => !$off->has($d) && !WeeklyHoliday::on($d)));
    }

    /**
     * Whose days ring for this person: the own ones, or for a guardian each child's.
     *
     * @return array<int, array{kind: string, programs: array<int, ?int>, leaves: array<int, array{0: string, 1: string}>, from: ?string, to: ?string}>
     */
    private function who(User $u): array
    {
        if ($u->headOfficeId !== null || (int) $u->institution_id !== (int) Tenancy::current()->id) return [];
        $since = CarbonImmutable::now(PresencePeople::ZONE)->toDateString();
        $ranges = fn ($q) => $q->where('status', 'approved')->whereDate('to_date', '>=', $since)->get(['from_date', 'to_date'])->map(fn ($l) => [$l->from_date->toDateString(), $l->to_date->toDateString()])->all();
        if (in_array($u->role, ['student', 'parent'], true)) {
            $ids = Student::active()->when($u->role === 'student', fn ($q) => $q->where('user_id', $u->id), fn ($q) => $q->whereHas('parents', fn ($w) => $w->whereKey($u->id)))->pluck('id');
            $out = [];
            foreach ($ids as $id) {
                $programs = Enrollment::where('student_id', $id)->where('status', 'active')->distinct()->pluck('program_id')->map(fn ($p) => (int) $p)->all();
                if ($programs) $out[] = ['kind' => 'student', 'programs' => $programs, 'leaves' => $ranges(StudentLeaveRequest::where('student_id', $id)), 'from' => null, 'to' => null];
            }
            return $out;
        }
        // an officer without a staff record (accountant, admin) keeps the hours of the staff
        [$kind, $payee] = $this->people->of($u) ?? [in_array($u->role, ['admin', 'accountant', 'institution_staff'], true) ? 'staff' : null, null];
        if (!$kind) return [];
        $leaves = LeaveApplication::where(fn ($q) => $q->where('user_id', $u->id)->when($kind === 'staff' && $payee, fn ($w) => $w->orWhere('staff_id', $payee->id)));
        return [['kind' => $kind, 'programs' => [null], 'leaves' => $ranges($leaves), 'from' => $payee?->joining_date?->toDateString(), 'to' => $payee?->leaving_date?->toDateString()]];
    }

    /** the phones that can ring: the app of D386 for Android, with a push token */
    public function phones(?array $userIds = null)
    {
        return MobileDevice::where('platform', 'android')->whereNull('revoked_at')->whereNotNull('push_token')->when($userIds !== null, fn ($q) => $q->whereIn('user_id', $userIds));
    }

    /** something that decides the list has changed: for these people, or for everybody (null) */
    public function changed(?array $userIds = null): void
    {
        $i = Tenancy::current();
        if (!$i || !$this->fcm->configured()) return;
        DB::afterCommit(fn () => Tenancy::as($i, function () use ($i, $userIds) {
            if ($userIds === [] || !$this->phones($userIds)->exists()) return;
            if ($userIds === null && !Cache::add(self::waiting($i->id), 1, self::WAIT * 5)) return;   // a new list for everybody waits already
            SendAlarmsJob::dispatch((int) $i->id, $userIds)->delay(self::WAIT);
        }));
    }

    public static function waiting(int $institutionId): string { return "alarms:waiting:{$institutionId}"; }

    /** AppServiceProvider: every place that saves one of these is covered, also a later one */
    public static function listen(): void
    {
        $tell = fn (?array $ids = null) => app(self::class)->changed($ids);
        Institution::updated(function (Institution $i) use ($tell) {
            $part = fn ($s) => array_map(fn ($k) => data_get($s, $k), ['hours', 'hr.weekly_holidays', 'presence.teacher_start', 'presence.staff_start', 'devices.staff_start', 'alarm']);
            if ((int) Tenancy::current()?->id === (int) $i->id && $part($i->getOriginal('settings')) !== $part($i->settings)) $tell();
        });
        Holiday::saved(fn () => $tell());
        Holiday::deleted(fn () => $tell());
        LeaveApplication::saved(function (LeaveApplication $l) use ($tell) {
            if ($l->wasChanged('status') || ($l->wasRecentlyCreated && $l->status === 'approved')) $tell(array_values(array_filter([(int) ($l->user_id ?? StaffMember::whereKey($l->staff_id)->value('user_id'))])));
        });
        StudentLeaveRequest::saved(function (StudentLeaveRequest $l) use ($tell) {
            if (!$l->wasChanged('status') && !($l->wasRecentlyCreated && $l->status === 'approved')) return;
            $s = Student::with('parents:id')->find($l->student_id);
            if ($s) $tell(array_values(array_filter([(int) $s->user_id, ...$s->parents->pluck('id')->map(fn ($id) => (int) $id)->all()])));
        });
    }
}
