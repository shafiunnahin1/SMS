<?php

namespace App\Services\Fees;

use App\Exceptions\BusinessException;
use App\Jobs\{RunSmsCampaignJob, SendDueBellsJob};
use App\Models\{AuditLog, Enrollment, SmsCampaign, SmsLog, Student, User};
use App\Services\{FeeService, ModuleGate};
use App\Services\Notifications\Bell;
use App\Services\Sms\{SmsAudience, SmsCampaigns, SmsTemplates};
use App\Support\{Money, Tenancy};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{Cache, DB};

/**
 * D377 DUE.1: reminders of unpaid fees. The bell and push go first and cost nothing; the SMS goes only to who has not opened the message
 * after some days (or at once to all, or not at all). A run is a row of sms_campaigns with kind = reminder; its audience holds the
 * students and what was chosen, never an amount. The dues are worked out again before the bell and before the SMS: who has paid gets nothing.
 */
class FeeReminders
{
    public const DAYS = 2;
    public const MAX_DAYS = 7;
    private const REST_DAYS = 3;
    private const REMEMBER = 600;      // seconds the dues of the list are used for the cost of a long list
    private const LONG = 300;          // a longer list is not worked out again while the admin waits (about 10-30 ms for each student); the bell and the SMS, in the queue, always do

    public function __construct(private FeeService $fees, private SmsAudience $audience, private SmsCampaigns $campaigns, private Bell $bell) {}

    public function options(): array
    {
        return ['days' => AutoFeeReminders::settings()['sms_days'], 'max_days' => self::MAX_DAYS, 'confirm_from' => SmsCampaigns::CONFIRM_FROM, 'sms' => $this->smsOn()];
    }

    /** the students of a class or a section with something to pay, by section and roll */
    public function students(array $f): array
    {
        $places = Enrollment::where('status', 'active')->whereHas('student', fn ($q) => $q->where('status', 'active'))
            ->when($f['batch_id'] ?? null, fn ($q, $id) => $q->where('batch_id', $id))->when($f['program_id'] ?? null, fn ($q, $id) => $q->where('program_id', $id))
            ->with(['student', 'student.user:id,name', 'student.parents:id', 'batch:id,name', 'program:id,name'])->orderBy('program_id')->orderBy('batch_id')->orderBy('roll_no')->orderBy('id')->get()->unique('student_id');
        $due = $this->dues($places->pluck('student'), fresh: true);
        $last = $this->lastReminders();
        $min = Money::toPaisa((string) ($f['min'] ?? '0'));
        return $places->filter(fn ($e) => ($due[$e->student_id] ?? 0) > 0 && $due[$e->student_id] >= $min)->map(fn ($e) => [
            'id' => $e->student_id, 'student_id' => $e->student->student_id, 'name' => $e->student->user?->name, 'roll' => $e->roll_no, 'program' => $e->program?->name, 'batch' => \App\Support\SectionName::short($e->batch),
            'due' => Money::format($due[$e->student_id]), 'account' => $e->student->parents->isNotEmpty(), 'phone' => (bool) $e->student->guardian_phone, 'last_at' => $last[$e->student_id] ?? null])->values()->all();
    }

    /** @return array<int, int> student => paisa */
    private function dues(Collection $students, bool $fresh = false): array
    {
        $key = fn (int $id) => 'fee-due:' . Tenancy::current()->id . ':' . $id;
        $out = [];
        foreach ($students as $s) {
            $paisa = $fresh ? null : Cache::get($key($s->id));
            if ($paisa === null) {
                $paisa = (int) $this->fees->dueLines($s)->sum(fn ($l) => Money::toPaisa($l['amount']));
                Cache::put($key($s->id), $paisa, self::REMEMBER);
            }
            $out[$s->id] = (int) $paisa;
        }
        return $out;
    }

    /** @return array<int, string> student => when the newest reminder told them */
    private function lastReminders(): array
    {
        $out = [];
        foreach (SmsCampaign::where('kind', 'reminder')->orderByDesc('id')->limit(60)->get(['id', 'audience', 'created_at']) as $c) {
            foreach ($c->audience['ids'] ?? [] as $id) $out[$id] ??= $c->created_at?->toIso8601String();
        }
        return $out;
    }

    private static function short(array $ids): bool { return count($ids) <= self::LONG; }

    /** who would be told and what the SMS would cost at most: nothing is kept, nothing goes */
    public function estimate(array $ids, bool $fresh = true): array
    {
        $students = $this->owing($ids, $fresh && self::short($ids));
        $sms = $this->campaigns->price($this->messages($students['due']));
        return ['students' => count($students['due']), 'accounts' => count($this->families($students['list']))] + $this->campaigns->priceView($sms, $this->smsOn());
    }

    /** @return array{list: Collection, due: array<int, int>} the active students of the list who still have something to pay */
    private function owing(array $ids, bool $fresh): array
    {
        $list = Student::whereIn('id', $ids)->where('status', 'active')->whereHas('enrollments', fn ($q) => $q->where('status', 'active'))->with(['user:id,name', 'parents:id'])->orderBy('id')->get();
        $due = array_filter($this->dues($list, $fresh), fn ($p) => $p > 0);
        return ['list' => $list->filter(fn ($s) => isset($due[$s->id]))->values(), 'due' => $due];
    }

    /** the SMS, one for each phone. @param int[] $seen students whose family needs no SMS */
    private function messages(array $due, array $seen = []): array
    {
        $loc = $this->campaigns->locale();
        $body = app(SmsTemplates::class)->text('fee_due', ['name' => '{student_name}', 'amount' => '{due_amount}'], $loc);
        return $this->audience->build(['type' => 'students', 'ids' => array_keys($due), 'due' => $due], $body, Tenancy::current(), $loc, seen: $seen);
    }

    /** @return array<int, Student[]> parent account => their children in the list */
    private function families(Collection $students): array
    {
        $out = [];
        foreach ($students as $s) foreach ($s->parents as $p) $out[$p->id][] = $s;
        return $out;
    }

    /** @param array{ids: int[], sms: string, days?: ?int, confirm?: ?string} $d sms: none | unseen | now */
    public function send(array $d, int $by): SmsCampaign
    {
        $ids = array_values(array_unique(array_map('intval', $d['ids'])));
        $mode = $d['sms'];
        $students = $this->owing($ids, self::short($ids));
        $accounts = count($this->families($students['list']));
        $sms = $mode === 'none' ? null : $this->campaigns->price($this->messages($students['due']));
        if (!$accounts && !($sms && $sms['to'])) throw new BusinessException('nobody to send to', 'sms_campaign_empty', 422);
        if ($sms) $this->mayGo($sms, $d['confirm'] ?? null, balance: $mode === 'now');
        $ids = array_keys($students['due']);
        $audience = ['type' => 'students', 'ids' => $ids, 'sms' => $mode] + ($mode === 'unseen' ? ['days' => (int) ($d['days'] ?? $this->options()['days'])] : []);
        $once = 'fee-reminder:' . Tenancy::current()->id . ':' . sha1(json_encode($ids));      // a second tap tells nobody twice
        if (!Cache::add($once, 1, 120)) throw new BusinessException('this reminder has just been sent', 'fee_reminder_repeated', 409);
        try {
            return $this->start($audience, $sms, $by);
        } catch (\Throwable $e) {
            Cache::forget($once);
            throw $e;
        }
    }

    /** DUE.2: a run nobody pressed for; the job sees to it that there is only one a day. @param ?int $days null = no SMS @param string $day the date it is for */
    public function auto(array $ids, ?int $days, string $day): ?SmsCampaign
    {
        $ids = array_keys($this->owing($ids, fresh: true)['due']);
        if (!$ids) return null;
        $sms = $days && $this->smsOn();
        return $this->start(['type' => 'students', 'ids' => $ids, 'sms' => $sms ? 'unseen' : 'none', 'auto' => $day] + ($sms ? ['days' => $days] : []), null, null);
    }

    private function start(array $audience, ?array $sms, ?int $by): SmsCampaign
    {
        return DB::transaction(function () use ($audience, $sms, $by) {
            $mode = $audience['sms'];
            $at = $this->campaigns->afterQuiet($mode === 'unseen' ? now()->addDays($audience['days']) : now());
            $now = $mode === 'now' && $at->lte(now());
            $c = SmsCampaign::create(['kind' => 'reminder', 'title' => __('fee_reminders.title'), 'body' => '', 'audience' => $audience, 'created_by' => $by,
                'status' => $mode === 'none' ? 'done' : ($now ? 'sending' : 'scheduled'), 'scheduled_at' => $at->copy()->setTimezone(config('app.timezone')),
                'finished_at' => $mode === 'none' ? now() : null, 'total_recipients' => $mode === 'now' ? count($sms['to']) : 0, 'segments_total' => $mode === 'now' ? $sms['parts'] : 0])->fresh();
            AuditLog::record('fee_reminder.sent', $c, ['students' => count($audience['ids']), 'sms' => $mode] + (isset($audience['auto']) ? ['auto' => true] : []));
            SendDueBellsJob::dispatch($c->id, $c->institution_id)->afterCommit();
            if ($now) RunSmsCampaignJob::dispatch($c->id, $c->institution_id)->afterCommit();
            return $c;
        });
    }

    private function mayGo(array $sms, ?string $confirm, bool $balance): void
    {
        if (!$sms['enabled'] || !$this->smsOn()) throw new BusinessException('SMS is switched off for this institution', 'sms_disabled', 409);
        $this->campaigns->checkTyped(count($sms['to']), $confirm);
        if ($balance && !$sms['own'] && $sms['cost'] > $sms['balance']) throw new BusinessException('SMS wallet balance too low', 'sms_quota_exceeded', 402);
    }

    private function smsOn(): bool { return app(ModuleGate::class)->allows(Tenancy::current(), 'sms'); }

    private static function key(SmsCampaign $c): string { return "fee-reminder:{$c->id}"; }

    /** in the queue: the bell with its push, one message for each parent with all their children's dues together */
    public function tell(SmsCampaign $c): void
    {
        $students = $this->owing($c->audience['ids'], fresh: true);
        foreach ($this->families($students['list']) as $parent => $children) {
            $this->bell->tell([$parent], 'fee_due_reminder', 'bell.fee_due', ['name' => implode(', ', array_map(fn ($s) => $s->user?->name, $children)),
                'amount' => Money::format(array_sum(array_map(fn ($s) => $students['due'][$s->id], $children)))], ['campaign_id' => $c->id], self::key($c));
        }
    }

    /** the moment of the SMS, in the queue: only who still owes, and (unless all were chosen) only families that have not opened the message */
    public function run(SmsCampaign $c): void
    {
        $due = $this->owing($c->audience['ids'], fresh: true)['due'];
        $m = $this->messages($due, $this->skipped($c));
        // D377 (5): an automatic SMS leaves out who had one about the dues in the last 3 days
        if (isset($c->audience['auto']) && !isset($c->audience['by_hand'])) $m['to'] = array_diff_key($m['to'], $this->toldLately());
        $this->campaigns->start($c, $this->campaigns->price($m));
        // D377 (6): a wallet that cannot pay for all: none went, and the admins are told
        if ($this->campaigns->view($c->refresh())['stopped'] === 'balance') {
            $this->bell->tell(User::inTenant()->where('role', 'admin')->where('is_active', true)->pluck('id')->all(), 'sms_low', 'bell.fee_due_short', [], ['campaign_id' => $c->id], self::key($c) . ':short');
        }
    }

    /** @return array<string, int> phones */
    private function toldLately(): array
    {
        return SmsLog::where('status', 'sent')->where('sent_at', '>', now()->subDays(self::REST_DAYS))->whereIn('campaign_id', SmsCampaign::where('kind', 'reminder')->select('id'))->pluck('id', 'to_phone')->all();
    }

    /** @return int[] students whose family gets no SMS any more */
    private function skipped(SmsCampaign $c): array { return $c->audience['sms'] === 'now' ? [] : array_keys($this->seen($c)); }

    /** @return array<int, string> student => when one of the parents opened it */
    private function seen(SmsCampaign $c): array
    {
        $children = $this->families(Student::whereIn('id', $c->audience['ids'])->with('parents:id')->get(['id']));
        $out = [];
        foreach ($this->bell->readBy(array_keys($children), self::key($c)) as $parent => $at) {
            if ($at) foreach ($children[$parent] as $s) $out[$s->id] = min($out[$s->id] ?? $at, $at);
        }
        return $out;
    }

    /** may the SMS to who has not seen it still go: it waits, none was chosen, or it was called off (by a person, or by a short wallet) before the first one */
    private function restOpen(SmsCampaign $c): bool
    {
        $a = $c->audience['sms'] ?? '';
        $open = $a === 'unseen' ? $c->status === 'scheduled' || ($c->status === 'cancelled' && !$c->total_recipients) : $a === 'none' && $c->status === 'done';
        return $open && $c->scheduled_at->gt(now()->subDays(30));
    }

    /** what the SMS to who has not seen it would cost now */
    public function rest(SmsCampaign $c): array
    {
        if (!$this->restOpen($c)) $this->wrongState();
        return $this->campaigns->priceView($this->restPrice($c), $this->smsOn());
    }

    private function restPrice(SmsCampaign $c): array { return $this->campaigns->price($this->messages($this->owing($c->audience['ids'], self::short($c->audience['ids']))['due'], array_keys($this->seen($c)))); }

    /** not waiting any longer: the SMS to who has not seen it goes now (at night: at 07:00) */
    public function sendRest(SmsCampaign $c, ?string $confirm): SmsCampaign
    {
        if (!$this->restOpen($c)) $this->wrongState();
        $sms = $this->restPrice($c);
        if (!$sms['to']) throw new BusinessException('nobody to send to', 'sms_campaign_empty', 422);
        $this->mayGo($sms, $confirm, balance: true);
        $at = $this->campaigns->afterQuiet(now());
        $now = $at->lte(now());
        // in one step, so two taps never send twice
        $changed = SmsCampaign::whereKey($c->id)->where('status', $c->status)->where('scheduled_at', $c->scheduled_at)->update(['status' => $now ? 'sending' : 'scheduled',
            'scheduled_at' => $at->copy()->setTimezone(config('app.timezone')), 'finished_at' => null, 'audience' => json_encode(['sms' => 'unseen', 'by_hand' => true] + $c->audience), 'total_recipients' => count($sms['to']), 'segments_total' => $sms['parts']]);
        if (!$changed) $this->wrongState();
        AuditLog::record('fee_reminder.sms_now', $c, ['recipients' => count($sms['to']), 'parts' => $sms['parts']]);
        if ($now) RunSmsCampaignJob::dispatch($c->id, $c->institution_id)->afterCommit();
        return $c->refresh();
    }

    public function view(SmsCampaign $c): array
    {
        $a = $c->audience;
        return ['students' => count($a['ids'] ?? []), 'sms' => $a['sms'] ?? 'none', 'days' => $a['days'] ?? null, 'auto' => isset($a['auto']), 'rest_open' => $this->restOpen($c)]
            + array_diff_key($this->campaigns->view($c), array_flip(['title', 'template_id', 'body', 'audience', 'audience_label']));
    }

    /** the SMS of the run, as in the campaigns; and how many families were told and have seen it */
    public function report(SmsCampaign $c, ?string $status, int $page): array
    {
        $r = $this->campaigns->report($c, $status, $page);
        $r['data']['campaign'] = $this->view($c);
        $told = $this->bell->readBy(array_keys($this->families(Student::whereIn('id', $c->audience['ids'])->with('parents:id')->get(['id']))), self::key($c));
        $r['data']['told'] = count($told);
        $r['data']['seen'] = count(array_filter($told));
        return $r;
    }

    /** the students of a run: seen, not seen, or without a parent account */
    public function people(SmsCampaign $c, ?string $seen, int $page): array
    {
        $at = $this->seen($c);
        $rows = Student::whereIn('id', $c->audience['ids'])->when($seen, fn ($q) => $seen === 'yes' ? $q->whereIn('id', array_keys($at)) : $q->whereNotIn('id', array_keys($at)))
            ->with(['user:id,name', 'parents:id'])->orderBy('id')->paginate(50, ['*'], 'page', $page);
        $sms = SmsLog::where('campaign_id', $c->id)->where('status', 'sent')->pluck('to_phone')->flip();
        return ['data' => collect($rows->items())->map(fn ($s) => ['id' => $s->id, 'student_id' => $s->student_id, 'name' => $s->user?->name, 'account' => $s->parents->isNotEmpty(), 'seen_at' => $at[$s->id] ?? null,
            'sms' => $sms->has((string) User::normalisePhone($s->guardian_phone))])->all(), 'meta' => ['page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()]];
    }

    private function wrongState(): never { throw new BusinessException('the reminder has moved on', 'sms_campaign_state', 409); }
}
