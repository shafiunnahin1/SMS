<?php

namespace App\Services\Presence;

use App\Models\{MobileDevice, PayrollRun, PresenceEvent};
use App\Services\Hr\PayrollFreeze;
use Carbon\CarbonImmutable;

// D383 (1), (13) WIFI.1: what the admin sees - a day of everybody, also in the trial, and the list of things a person should look at.
// Nothing here changes an attendance.
class PresenceReview
{
    public function __construct(private PresencePeople $people, private PresenceDay $day, private PayrollFreeze $freeze) {}

    /** each person with a login: what the routers say and what the attendance row says */
    public function day(string $date): array
    {
        $events = $this->day->events($date);
        $people = $this->people->all();
        $rows = [];
        foreach (['teacher', 'staff'] as $type) {
            $rows[$type] = PresenceDay::model($type)::whereDate('date', $date)->get()->keyBy($type . '_id');
        }
        $phones = MobileDevice::where('attendance_status', 'approved')->whereNull('revoked_at')->get()->keyBy('user_id');
        $list = [];
        foreach ($people as $userId => [$type, $payee]) {
            $r = $this->day->compute($events, $userId);
            $list[] = ['user_id' => $userId, 'type' => $type, 'id' => $payee->id, 'name' => $payee->user->name] + $this->computed($type, $date, $r)
                + ['row' => self::row($rows[$type]->get($payee->id)), 'by_hand' => PresencePeople::byHand($payee->user), 'phone' => self::phone($phones->get($userId))];
        }
        usort($list, fn ($a, $b) => [$a['type'] === 'staff', $a['name']] <=> [$b['type'] === 'staff', $b['name']]);
        return ['date' => $date, 'working_day' => $this->people->workingDay($date), 'people' => $list];
    }

    public function computed(string $type, string $date, array $r): array
    {
        $in = $r['in'] ? PresenceDay::clock($r['in']) : null;
        return ['check_in' => $in ? substr($in, 0, 5) : null, 'check_out' => $r['out'] ? substr(PresenceDay::clock($r['out']), 0, 5) : null,
            'late' => $in !== null && $this->day->late($type, $date, $in), 'undecided' => $r['held'], 'source' => $r['source']];
    }

    /** D383 (4) WIFI.2: none = no approved phone, unknown = it has not told its state yet, off = the permission or the location is missing */
    public static function phone(?MobileDevice $p): string
    {
        if (!$p) return 'none';
        if ($p->isBrowser()) return 'browser';   // WIFI.3: only by its button
        if ($p->attendance_location_on === false || ($p->attendance_permission !== null && $p->attendance_permission !== 'always')) return 'off';
        return $p->attendance_permission === null ? 'unknown' : 'on';
    }

    public static function row($row): ?array
    {
        if (!$row) return null;
        $hm = fn (?string $t) => $t === null ? null : substr($t, 0, 5);
        return ['status' => $row->status, 'check_in' => $hm($row->getRawOriginal('check_in')), 'check_out' => $hm($row->getRawOriginal('check_out')), 'by_hand' => $row->marked_by !== null];
    }

    public function all(): array
    {
        $people = $this->people->all();
        return ['clock' => $this->clock($people), 'payroll' => $this->payroll($people), 'silent' => $this->silent($people), 'together' => $this->twins($people)];
    }

    /** events of a phone whose clock was wrong; one goes off the list when that day is entered by hand */
    private function clock(array $people): array
    {
        return PresenceEvent::where('clock_suspect', true)->where('received_at', '>=', now()->subDays(30))->orderByDesc('received_at')->limit(200)->get()
            ->filter(fn ($e) => isset($people[$e->user_id]) && !$this->byHand($people[$e->user_id], PresencePeople::dateOf($e->received_at)))
            ->map(fn ($e) => $this->event($e, $people))->values()->all();
    }

    /** events of a month whose pay is approved already: they changed nothing */
    private function payroll(array $people): array
    {
        $held = [];
        return PresenceEvent::where('clock_suspect', false)->where('received_at', '>=', now()->subDays(60))->orderByDesc('received_at')->limit(2000)->get()
            ->filter(function ($e) use ($people, &$held) {
                if (!isset($people[$e->user_id])) return false;
                [$type, $payee] = $people[$e->user_id];
                $date = PresencePeople::dateOf($e->occurred_at);
                $month = $held["{$type}:{$payee->id}:" . substr($date, 0, 7)] ??= [$this->freeze->holds($type, $payee->id, $date), $this->approvedAt($type, $payee->id, $date)];
                return $month[0] && $month[1] && $e->received_at->gt($month[1]);
            })->take(200)->map(fn ($e) => $this->event($e, $people))->values()->all();
    }

    private function approvedAt(string $type, int $id, string $date): ?CarbonImmutable
    {
        $at = PayrollRun::where('month', substr($date, 0, 7))->whereIn('status', ['approved', 'paid'])->where('kind', '!=', 'bonus')
            ->whereHas('items', fn ($q) => $q->where('payee_type', $type)->where('payee_id', $id))->min('approved_at');
        return $at ? CarbonImmutable::parse($at) : null;
    }

    /** approved phones that said nothing on the last whole working day; Android may have taken the permission away, so no push is relied on */
    public function silent(array $people): array
    {
        $day = CarbonImmutable::today(PresencePeople::ZONE)->subDay();
        for ($n = 0; $n < 14 && !$this->people->workingDay($day->toDateString()); $n++) $day = $day->subDay();
        $date = $day->toDateString();
        [$from] = PresencePeople::bounds($date);
        return MobileDevice::phones()->where('attendance_status', 'approved')->whereNull('revoked_at')->where('attendance_status_at', '<', $from)
            ->where(fn ($q) => $q->whereNull('attendance_seen_at')->orWhere('attendance_seen_at', '<', $from))->get()
            ->filter(fn ($p) => isset($people[$p->user_id]) && !$this->people->onLeave($people[$p->user_id][0], $people[$p->user_id][1], $date))
            ->map(fn ($p) => ['phone_id' => $p->id, 'user_id' => $p->user_id, 'name' => $people[$p->user_id][1]->user->name, 'last_seen_at' => $p->attendance_seen_at?->toIso8601String(), 'date' => $date])->values()->all();
    }

    /** two phones that came and left at the same moment on several days: perhaps one person carries both. A mark, nothing more. */
    private function twins(array $people): array
    {
        $days = [];
        PresenceEvent::where('clock_suspect', false)->where('occurred_at', '>=', now()->subDays((int) config('presence.twin_window_days')))->orderBy('occurred_at')
            ->get(['user_id', 'event', 'occurred_at'])->each(function ($e) use (&$days, $people) {
                if (!isset($people[$e->user_id])) return;
                $d = &$days[PresencePeople::dateOf($e->occurred_at)][$e->user_id];
                if ($e->event === 'in') $d['in'] ??= $e->occurred_at->getTimestamp();
                else $d['out'] = $e->occurred_at->getTimestamp();
            });
        $same = [];
        $near = (int) config('presence.twin_seconds');
        foreach ($days as $day) {
            $day = array_filter($day, fn ($d) => isset($d['in'], $d['out']));
            $ids = array_keys($day);
            sort($ids);
            foreach ($ids as $n => $a) foreach (array_slice($ids, $n + 1) as $b) {
                if (abs($day[$a]['in'] - $day[$b]['in']) <= $near && abs($day[$a]['out'] - $day[$b]['out']) <= $near) $same["{$a}:{$b}"] = ($same["{$a}:{$b}"] ?? 0) + 1;
            }
        }
        $out = [];
        foreach ($same as $pair => $count) {
            if ($count < (int) config('presence.twin_days')) continue;
            [$a, $b] = array_map('intval', explode(':', $pair));
            $out[] = ['user_ids' => [$a, $b], 'names' => [$people[$a][1]->user->name, $people[$b][1]->user->name], 'days' => $count];
        }
        return $out;
    }

    private function byHand(array $person, string $date): bool
    {
        [$type, $payee] = $person;
        return PresenceDay::model($type)::where($type . '_id', $payee->id)->whereDate('date', $date)->whereNotNull('marked_by')->exists();
    }

    private function event(PresenceEvent $e, array $people): array
    {
        [$type, $payee] = $people[$e->user_id];
        return ['event_id' => $e->id, 'user_id' => $e->user_id, 'type' => $type, 'id' => $payee->id, 'name' => $payee->user->name, 'event' => $e->event,
            'phone_time' => $e->occurred_at->toIso8601String(), 'received_at' => $e->received_at->toIso8601String(), 'source' => $e->source];
    }
}
