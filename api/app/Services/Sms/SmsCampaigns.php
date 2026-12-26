<?php

namespace App\Services\Sms;

use App\Exceptions\BusinessException;
use App\Jobs\{RunSmsCampaignJob, SendCampaignSmsJob};
use App\Models\{AuditLog, Batch, Program, SmsCampaign, SmsLog, SmsTemplate};
use App\Services\{InstitutionSettings, SmsService};
use App\Support\{Money, SmsSegments, Tenancy};
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * D374 (5) CPL.2, communication-plus.md section 2. draft -> (scheduled ->) sending -> done; draft, scheduled and sending can be cancelled.
 * Nobody is written to before the admin has seen the recipients, parts and cost. A campaign is never sent between 22:00 and 07:00
 * nor to a phone whose guardian switched SMS off.
 */
class SmsCampaigns
{
    public const CONFIRM_FROM = 500;
    private const DAILY_CAP = 1000;
    private const ZONE = 'Asia/Dhaka';

    public function __construct(private SmsAudience $audience, private SmsService $sms) {}

    public function locale(): string { return app(InstitutionSettings::class)->language(Tenancy::current())['sms_locale']; }

    /** what the form needs: the language of the texts, the words per audience and the institution's own ordinary texts */
    public function options(): array
    {
        $loc = $this->locale();
        return ['locale' => $loc, 'confirm_from' => self::CONFIRM_FROM, 'daily_cap' => $this->cap(),
            'audiences' => collect(SmsAudience::TYPES)->map(fn ($t) => ['type' => $t, 'label' => $this->audience->name($t),
                'words' => array_map(fn ($w) => ['word' => $w, 'label' => __("sms_templates.words.{$w}")], SmsAudience::words($t))])->all(),
            'templates' => SmsTemplate::where('is_system', false)->where('is_active', true)->where('category', 'promotional')->orderBy('name')->get()
                ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'text' => $r->body[$loc] ?? null])->filter(fn ($r) => $r['text'])->values()->all()];
    }

    public function save(?SmsCampaign $c, array $d, int $by): SmsCampaign
    {
        $a = ['type' => $d['audience']['type']];
        if (in_array($a['type'], ['program', 'batch'], true)) {
            $a['ids'] = array_values(array_unique(array_map('intval', $d['audience']['ids'] ?? [])));
            $model = $a['type'] === 'program' ? Program::class : Batch::class;
            if (!$a['ids'] || $model::whereIn('id', $a['ids'])->count() !== count($a['ids'])) throw ValidationException::withMessages(['audience.ids' => __('sms_campaigns.choose')]);
        }
        $body = trim(str_replace("\r\n", "\n", $d['body']));
        app(SmsTemplates::class)->checkOwn($this->locale(), $body, SmsAudience::words($a['type']));
        if (!empty($d['template_id'])) SmsTemplate::where('is_system', false)->findOrFail($d['template_id']);
        $values = ['title' => $d['title'], 'template_id' => $d['template_id'] ?? null, 'body' => $body, 'audience' => $a];
        if (!$c) return SmsCampaign::create($values + ['kind' => 'campaign', 'status' => 'draft', 'created_by' => $by])->fresh();
        $c->update($values);
        return $c;
    }

    /** the recipients with their texts, and what they cost now */
    private function count(SmsCampaign $c): array
    {
        $i = Tenancy::current()->fresh();
        $own = $this->sms->ownRoute($i);
        $r = $this->audience->build($c->audience, $c->body, $i, $this->locale());
        $parts = 0;
        foreach ($r['to'] as $text) $parts += SmsSegments::billable($this->sms->compose($text, $own ?? $this->sms->universalRoute(), $i));
        $cost = $own ? 0 : $parts * Money::toPaisa($this->sms->rate());
        return $r + ['parts' => $parts, 'own' => (bool) $own, 'enabled' => $own || $i->sms_universal_enabled, 'cost' => $cost, 'balance' => Money::toPaisa((string) $i->sms_balance)];
    }

    /** what the admin sees before anything is sent */
    public function estimate(SmsCampaign $c): array
    {
        $n = $this->count($c);
        $total = count($n['to']);
        return ['recipients' => $total, 'refused' => $n['refused'], 'no_number' => $n['no_number'], 'parts' => $n['parts'], 'sample' => reset($n['to']) ?: null,
            'own_route' => $n['own'], 'enabled' => $n['enabled'], 'cost' => $n['own'] ? null : Money::format($n['cost']), 'balance' => $n['own'] ? null : Money::format($n['balance']),
            'enough' => $n['cost'] <= $n['balance'] || $n['own'], 'typed' => $total >= self::CONFIRM_FROM, 'cap_left' => max(0, $this->cap() - $this->usedOn(now())),
            'goes_at' => $this->afterQuiet(now())->toIso8601String()];
    }

    /** Send now ($at = null) or at a set time. In the quiet hours it waits for 07:00. */
    public function launch(SmsCampaign $c, ?string $confirm, ?CarbonInterface $at = null): SmsCampaign
    {
        if ($c->status !== 'draft') $this->wrongState();
        if ($at && $at->lt(now()->addMinutes(2))) throw ValidationException::withMessages(['scheduled_at' => __('sms_campaigns.too_soon')]);
        $n = $this->count($c);
        $total = count($n['to']);
        if (!$total) throw new BusinessException('nobody to send to', 'sms_campaign_empty', 422);
        if (!$n['enabled']) throw new BusinessException('SMS is switched off for this institution', 'sms_disabled', 409);
        if ($total >= self::CONFIRM_FROM && $this->digits($confirm) !== (string) $total) {
            throw ValidationException::withMessages(['confirm' => __('sms_campaigns.type_count', ['count' => $total])]);
        }
        if (!$n['own'] && $n['cost'] > $n['balance']) throw new BusinessException('SMS wallet balance too low', 'sms_quota_exceeded', 402);
        $when = $this->afterQuiet($at ?? now());
        if ($this->usedOn($when) + $total > $this->cap()) throw new BusinessException('daily SMS limit', 'sms_daily_cap', 422, ['max' => $this->cap()]);
        $now = $when->lte(now());
        // the state is changed in one step, so two clicks never send twice
        $changed = SmsCampaign::whereKey($c->id)->where('status', 'draft')->update(['status' => $now ? 'sending' : 'scheduled', 'scheduled_at' => $when->copy()->setTimezone(config('app.timezone')),
            'total_recipients' => $total, 'segments_total' => $n['parts']]);
        if (!$changed) $this->wrongState();
        $c->refresh();
        AuditLog::record($now ? 'sms_campaign.sent' : 'sms_campaign.scheduled', $c, ['recipients' => $total, 'parts' => $n['parts']]);
        if ($now) RunSmsCampaignJob::dispatch($c->id, $c->institution_id)->afterCommit();
        return $c;
    }

    /** before it starts: nothing goes; while it runs: the rest does not go */
    public function cancel(SmsCampaign $c): SmsCampaign
    {
        $was = $c->status;
        if (!SmsCampaign::whereKey($c->id)->whereIn('status', ['draft', 'scheduled', 'sending'])->update(['status' => 'cancelled', 'finished_at' => now()])) $this->wrongState();
        AuditLog::record('sms_campaign.cancelled', $c, ['was' => $was]);
        return $c->refresh();
    }

    /** every minute: the campaigns whose time has come. In the quiet hours (a scheduler that was down) they wait. */
    public function sweep(): int
    {
        // a run whose last jobs were lost never stays "sending"
        SmsCampaign::where('kind', 'campaign')->where('status', 'sending')->where('scheduled_at', '<', now()->subHours(30))
            ->update(['status' => 'done', 'finished_at' => now(), 'failed_count' => DB::raw('GREATEST(0, total_recipients - sent_count)')]);
        if ($this->isQuiet(now())) return 0;
        $n = 0;
        foreach (SmsCampaign::where('kind', 'campaign')->where('status', 'scheduled')->where('scheduled_at', '<=', now())->orderBy('id')->get() as $c) {
            if (!SmsCampaign::whereKey($c->id)->where('status', 'scheduled')->update(['status' => 'sending'])) continue;
            RunSmsCampaignJob::dispatch($c->id, $c->institution_id);
            $n++;
        }
        return $n;
    }

    /** the start: the people of this moment, one job for each phone. A wallet that has become too short stops it before the first SMS. */
    public function run(SmsCampaign $c): void
    {
        if ($c->status !== 'sending') return;
        $n = $this->count($c);
        if (!$n['enabled']) { $this->stop($c, 'disabled'); return; }
        if (!$n['own'] && $n['cost'] > $n['balance']) { $this->stop($c, 'balance'); return; }
        $c->update(['total_recipients' => count($n['to']), 'segments_total' => $n['parts']]);
        if (!$n['to']) { $this->finishIfDone($c); return; }
        foreach ($n['to'] as $phone => $text) SendCampaignSmsJob::dispatch($c->id, (string) $phone, $text, $c->institution_id);
    }

    public function stop(SmsCampaign $c, string $why): void
    {
        if (!SmsCampaign::whereKey($c->id)->where('status', 'sending')->update(['status' => 'cancelled', 'finished_at' => now()])) return;
        AuditLog::record('sms_campaign.stopped', $c, ['why' => $why], $c->created_by);
    }

    /** one phone is finished with, for good */
    public function tick(SmsCampaign $c, bool $sent): void
    {
        SmsCampaign::whereKey($c->id)->increment($sent ? 'sent_count' : 'failed_count');
        $this->finishIfDone($c);
    }

    private function finishIfDone(SmsCampaign $c): void
    {
        SmsCampaign::whereKey($c->id)->where('status', 'sending')->whereRaw('sent_count + failed_count >= total_recipients')->update(['status' => 'done', 'finished_at' => now()]);
    }

    /** start included, end not: 22:00, 23:30 and 06:59 are quiet, 07:00 and 21:59 are not */
    public function isQuiet(CarbonInterface $t): bool
    {
        [$from, $to] = $this->quietHours();
        $at = $t->copy()->setTimezone(self::ZONE)->format('H:i');
        return $from <= $to ? ($at >= $from && $at < $to) : ($at >= $from || $at < $to);
    }

    public function afterQuiet(CarbonInterface $t): CarbonInterface
    {
        if (!$this->isQuiet($t)) return $t;
        $local = $t->copy()->setTimezone(self::ZONE);
        $end = $local->copy()->setTimeFromTimeString($this->quietHours()[1]);
        return $end->lte($local) ? $end->addDay() : $end;
    }

    public function view(SmsCampaign $c): array
    {
        return ['id' => $c->id, 'title' => $c->title, 'template_id' => $c->template_id, 'body' => $c->body, 'audience' => $c->audience, 'audience_label' => $this->audience->label($c->audience),
            'status' => $c->status, 'scheduled_at' => $c->scheduled_at?->toIso8601String(), 'created_at' => $c->created_at?->toIso8601String(), 'finished_at' => $c->finished_at?->toIso8601String(),
            'recipients' => $c->total_recipients, 'parts' => $c->segments_total, 'sent' => $c->sent_count, 'failed' => $c->failed_count,
            'stopped' => $c->status === 'cancelled' ? (AuditLog::where('institution_id', $c->institution_id)->where('action', 'sms_campaign.stopped')->where('model_id', $c->id)->latest('id')->first()?->new_data['why'] ?? null) : null];
    }

    /** the last word on every phone (a retried one has more rows), newest first; and what was taken from the wallet */
    public function report(SmsCampaign $c, ?string $status, int $page): array
    {
        $rows = SmsLog::where('campaign_id', $c->id)->whereIn('id', SmsLog::where('campaign_id', $c->id)->selectRaw('MAX(id)')->groupBy('to_phone'))
            ->when($status, fn ($q) => $q->where('status', $status))->orderByDesc('id')->paginate(50, ['*'], 'page', $page);
        return ['data' => ['campaign' => $this->view($c), 'cost' => Money::format(Money::toPaisa((string) (SmsLog::where('campaign_id', $c->id)->sum('cost') ?: '0'))),
            'rows' => collect($rows->items())->map(fn ($l) => ['id' => $l->id, 'phone' => $l->to_phone, 'status' => $l->status, 'error' => $l->error, 'parts' => $l->segments, 'at' => $l->sent_at?->toIso8601String()])->all()],
            'meta' => ['page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()]];
    }

    private function quietHours(): array
    {
        $q = (Tenancy::current()?->settings ?? [])['sms']['quiet_hours'] ?? null;
        return is_array($q) && preg_match('/^\d\d:\d\d$/', $q[0] ?? '') && preg_match('/^\d\d:\d\d$/', $q[1] ?? '') ? [$q[0], $q[1]] : ['22:00', '07:00'];
    }

    private function cap(): int { return max(1, (int) ((Tenancy::current()?->settings ?? [])['sms']['daily_cap'] ?? self::DAILY_CAP)); }

    /** SMS of the campaigns of that day: planned ones with all their recipients, a cancelled one only with what had gone */
    private function usedOn(CarbonInterface $day): int
    {
        $from = $day->copy()->setTimezone(self::ZONE)->startOfDay()->setTimezone(config('app.timezone'));
        return (int) SmsCampaign::where('kind', 'campaign')->whereIn('status', ['scheduled', 'sending', 'done', 'cancelled'])->where('scheduled_at', '>=', $from)
            ->where('scheduled_at', '<', $from->copy()->addDay())->sum(DB::raw("CASE WHEN status = 'cancelled' THEN sent_count ELSE total_recipients END"));
    }

    /** the typed number, in Bangla or English digits */
    private function digits(?string $v): string
    {
        return preg_replace('/\D/', '', strtr((string) $v, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));
    }

    private function wrongState(): never { throw new BusinessException('the campaign has moved on', 'sms_campaign_state', 409); }
}
