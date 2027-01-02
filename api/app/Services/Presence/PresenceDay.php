<?php

namespace App\Services\Presence;

use App\Models\{DevicePunch, PresenceEvent, PresenceGap, StaffAttendance, StaffAttendanceRequest, StaffMember, Teacher, TeacherAttendance};
use App\Services\Hr\PayrollFreeze;
use App\Services\Notifications\PresenceAnnouncer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// D383 (1) WIFI.1 (mobile-app.md section 9): the events of one day -> each person's first arrival, last leaving and the gaps between.
//  - away for less than `away_minutes` is no leaving; otherwise the time of leaving is the moment the phone left;
//  - most phones leaving within a few minutes is looked at together: when at least half of them come back the same day the network was
//    down and nobody left; when they do not come back within an hour they went home. Until then nothing is written;
//  - an event of a phone with a wrong clock is never counted, it waits on the admin's list.
// The result is always worked out anew from the events, so a late or repeated event ends in the same row. A row marked by hand, an
// approved leave, a holiday and a month whose pay is approved are left alone. In the trial nothing at all is written.
class PresenceDay
{
    public function __construct(private PresenceSettings $settings, private PresencePeople $people, private PayrollFreeze $freeze, private PresenceAnnouncer $news) {}

    /** @return array<int, Collection> user id => the counted events of the Dhaka day, oldest first */
    public function events(string $date): array
    {
        [$from, $to] = PresencePeople::bounds($date);
        return PresenceEvent::where('clock_suspect', false)->where('occurred_at', '>=', $from)->where('occurred_at', '<', $to)
            ->orderBy('occurred_at')->orderBy('id')->get()->groupBy('user_id')->all();
    }

    /**
     * What the day says for one person. `held`: the phone left, but it is not known yet whether the person did.
     *
     * @param  array<int, Collection>  $day  events() of that date
     * @return array{in: ?CarbonImmutable, out: ?CarbonImmutable, source: ?string, held: bool, gaps: array<int, array{out: CarbonImmutable, in: CarbonImmutable, kind: string}>}
     */
    public function compute(array $day, int $userId): array
    {
        $away = (int) $this->settings->all()['away_minutes'] * 60;
        $first = $open = null;
        $gaps = [];
        foreach ($day[$userId] ?? [] as $e) {
            if ($e->event === 'out') {
                if ($first) $open = $e;
                continue;
            }
            $first ??= $e;
            if ($open && self::seconds($open, $e) >= $away) {
                $gaps[] = ['out' => CarbonImmutable::instance($open->occurred_at), 'in' => CarbonImmutable::instance($e->occurred_at), 'kind' => $this->together($day, $open)['down'] ? 'network_down' : 'gap'];
            }
            $open = null;
        }
        $out = null;
        $held = false;
        if ($open) {
            $pressed = in_array($open->source, ['button', 'browser'], true);   // the person said it: nothing to wait for
            $all = $pressed ? ['most' => false, 'down' => false] : $this->together($day, $open);
            $wait = match (true) {
                $pressed => 0,
                $all['most'] => max((int) config('presence.network_hold_minutes') * 60, $away),
                default => $away + (int) config('presence.window_minutes') * 60,   // the others of a leaving together report within these minutes
            };
            // phones report together after an outage, so a leaving also waits a few minutes from its arrival for the others
            $from = max($open->occurred_at->getTimestamp() + $wait, $pressed ? 0 : $open->received_at->getTimestamp() + (int) config('presence.window_minutes') * 60);
            $held = !$all['down'] && now()->getTimestamp() < $from;
            if (!$all['down'] && !$held) $out = CarbonImmutable::instance($open->occurred_at);
        }
        return ['in' => $first ? CarbonImmutable::instance($first->occurred_at) : null, 'out' => $out, 'source' => $first?->source, 'held' => $held, 'gaps' => $gaps];
    }

    /** the phones that left the router around the moment $e did: most of those present? did at least half of them come back? */
    private function together(array $day, PresenceEvent $e): array
    {
        $w = (int) config('presence.window_minutes') * 60;
        $at = $e->occurred_at->getTimestamp();
        $present = $left = $back = 0;
        foreach ($day as $events) {
            $here = false;
            $gone = $returned = false;
            foreach ($events as $x) {
                if ($x->source === 'browser') continue;                // WIFI.3: a browser never leaves the router, so it says nothing about the network
                $t = $x->occurred_at->getTimestamp();
                if ($t < $at - $w) $here = $x->event === 'in';
                elseif ($t <= $at + $w && $x->event === 'in') $gone ? $returned = true : $here = true;
                elseif ($t <= $at + $w && $here && $x->source === 'wifi') [$gone, $returned] = [true, false];
                elseif ($t > $at + $w && $gone && $x->event === 'in') $returned = true;
            }
            $present += (int) $here;
            $left += (int) $gone;
            $back += (int) $returned;
        }
        $most = $present >= (int) config('presence.network_min_phones') && $left > $present * (float) config('presence.network_ratio');
        return ['most' => $most, 'down' => $most && $back * 2 >= $left];
    }

    /** everyone who has an event that day (or only $only) */
    public function settle(string $date, ?int $only = null): void
    {
        if ($this->settings->mode() !== 'on') return;
        $day = $this->events($date);
        $people = $this->people->all();
        foreach (array_keys($day) as $userId) {
            if (($only === null || $only === (int) $userId) && isset($people[$userId])) $this->write($people[$userId][0], $people[$userId][1], $date);
        }
    }

    /** @return string why nothing is written for this person and day, or '' */
    public function blocked(string $type, Teacher|StaffMember $payee, string $date): string
    {
        return match (true) {
            !$this->people->employed($payee, $date) => 'not_employed',
            $this->freeze->holds($type, $payee->id, $date) => 'payroll',
            !$this->people->workingDay($date) => 'holiday',
            $this->people->onLeave($type, $payee, $date) => 'leave',
            StaffAttendanceRequest::voided($type, $payee->id, $date) => 'cancelled',   // D383 (12) WIFI.6
            default => '',
        };
    }

    private function write(string $type, Teacher|StaffMember $payee, string $date): void
    {
        DB::transaction(function () use ($type, $payee, $date) {
            $payee::whereKey($payee->id)->lockForUpdate()->first();   // an event and the settling command at once: one after the other
            $r = $this->compute($this->events($date), (int) $payee->user_id);
            if (!$r['in'] || $this->blocked($type, $payee, $date) !== '') return;
            $this->gaps((int) $payee->user_id, $date, $r['gaps']);

            $model = self::model($type);
            $row = $model::where($type . '_id', $payee->id)->whereDate('date', $date)->lockForUpdate()->first();
            if ($row && $row->marked_by !== null) return;                       // marked by hand: never changed
            [$in, $out] = $this->withPunches($type, $payee->id, $date, self::clock($r['in']), $r['out'] ? self::clock($r['out']) : null);
            [$wasIn, $wasOut] = $row ? [$row->getRawOriginal('check_in'), $row->getRawOriginal('check_out')] : [null, null];
            if ($r['held']) $out ??= $wasOut;                                   // e.g. the button first, the router a little later
            if ($row && $wasIn === $in && $wasOut === $out) return;
            if (!$row) $row = new $model([$type . '_id' => $payee->id, 'date' => $date, 'note' => $r['source'], 'marked_by' => null]);
            if ($wasIn !== $in) $row->status = $this->late($type, $date, $in) ? 'late' : 'present';
            $row->fill(['check_in' => $in, 'check_out' => $out])->save();

            if ($wasIn === null) $this->news->checkedIn($type, $payee, $date, $in);
            if ($out !== null && $wasOut === null) $this->news->checkedOut($type, $payee, $date, $out);
        });
    }

    /** the card or finger of the same day on an attendance device counts as well */
    private function withPunches(string $type, int $id, string $date, string $in, ?string $out): array
    {
        [$from, $to] = PresencePeople::bounds($date);
        $times = DevicePunch::where('person_type', $type)->where('person_id', $id)->where('status', 'processed')
            ->where('punched_at', '>=', $from->utc()->format('Y-m-d H:i:s'))->where('punched_at', '<', $to->utc()->format('Y-m-d H:i:s'))
            ->orderBy('punched_at')->get(['id', 'punched_at'])->map(fn ($p) => self::clock(CarbonImmutable::parse($p->getRawOriginal('punched_at'), 'UTC')));
        if ($times->isNotEmpty()) {
            $in = min($in, $times->first());
            if ($times->last() > $in) $out = $out === null ? $times->last() : max($out, $times->last());
        }
        return [$in, $out !== null && $out > $in ? $out : null];
    }

    public function late(string $type, string $date, string $in): bool
    {
        $start = $this->settings->start($type, null, $date);
        return $start !== null && strtotime("{$date} {$in}") - strtotime("{$date} {$start}:00") > (int) $this->settings->all()['late_minutes'] * 60;
    }

    /** a gap is counted by itself (lenient); one that turns out to be the network, or to end at another time, gets a new row over the old one */
    private function gaps(int $userId, string $date, array $gaps): void
    {
        $known = PresenceGap::current()->where('user_id', $userId)->whereDate('date', $date)->get()->keyBy(fn ($g) => $g->out_at->getTimestamp());
        foreach ($gaps as $g) {
            $old = $known->get($g['out']->getTimestamp());
            if ($old && ($old->decided_by !== null || ($old->kind === $g['kind'] && $old->in_at?->getTimestamp() === $g['in']->getTimestamp()))) continue;
            PresenceGap::create(['user_id' => $userId, 'date' => $date, 'out_at' => $g['out'], 'in_at' => $g['in'], 'kind' => $g['kind'], 'status' => 'auto_counted', 'supersedes_id' => $old?->id]);
        }
    }

    /** @return class-string<TeacherAttendance|StaffAttendance> */
    public static function model(string $type): string { return $type === 'teacher' ? TeacherAttendance::class : StaffAttendance::class; }

    public static function clock(CarbonImmutable $at): string { return $at->setTimezone(PresencePeople::ZONE)->format('H:i:s'); }

    private static function seconds(PresenceEvent $a, PresenceEvent $b): int { return $b->occurred_at->getTimestamp() - $a->occurred_at->getTimestamp(); }
}
