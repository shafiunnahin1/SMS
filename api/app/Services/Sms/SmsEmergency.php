<?php

namespace App\Services\Sms;

use App\Exceptions\BusinessException;
use App\Jobs\{RunSmsCampaignJob, SendCampaignSmsJob};
use App\Models\{AuditLog, SmsCampaign, SmsLog, SmsTemplate};
use App\Services\Notifications\Bell;
use App\Services\SmsService;
use App\Support\{Money, SmsSegments, Tenancy};
use Illuminate\Support\Facades\{Cache, DB};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * D374 (6) CPL.3, communication-plus.md section 4: a message that goes at once, also at night and also to a guardian who switched ordinary
 * SMS off, by SMS, bell and push. A row of sms_campaigns with kind = emergency; an "all is well" is one more, with audience.after = the first.
 * A wallet that is too short stops nothing: what it pays for goes, the report lists the rest.
 */
class SmsEmergency
{
    /** what is typed to confirm, in the languages of the site */
    private const WORDS = ['জরুরি', 'জরুরী', 'emergency'];

    public function __construct(private SmsAudience $audience, private SmsCampaigns $campaigns, private SmsService $sms) {}

    /** the same text for everybody, so also the same words: no child's name */
    public static function words(): array { return SmsAudience::words('staff'); }

    public function options(): array
    {
        $loc = $this->campaigns->locale();
        $fits = fn (string $text) => !preg_match_all('/\{([^{}]*)\}/u', $text, $m) || !array_diff($m[1], self::words());
        return ['locale' => $loc, 'words' => array_map(fn ($w) => ['word' => $w, 'label' => __("sms_templates.words.{$w}")], self::words()),
            'audiences' => array_map(fn ($t) => ['type' => $t, 'label' => $this->audience->name($t)], SmsAudience::offered()),
            'templates' => SmsTemplate::where('is_system', false)->where('is_active', true)->where('category', 'emergency')->orderBy('name')->get()
                ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'text' => $r->body[$loc] ?? ''])->filter(fn ($r) => $r['text'] !== '' && $fits($r['text']))->values()->all()];
    }

    /** the text and the people as they are kept, or a 422 */
    private function checked(array $d): array
    {
        $body = trim(str_replace("\r\n", "\n", $d['body']));
        $audience = $this->campaigns->checkAudience($d['audience']);
        app(SmsTemplates::class)->checkOwn($this->campaigns->locale(), $body, self::words());
        return [$body, $audience];
    }

    public function estimate(array $d): array
    {
        [$body, $audience] = $this->checked($d);
        $r = $this->audience->build($audience, $body, Tenancy::current(), $this->campaigns->locale(), askConsent: false);
        return $this->price($r['to']) + ['no_number' => $r['no_number'], 'accounts' => count($this->audience->accounts($audience))];
    }

    /** @param array<string, string> $to phone => text */
    private function price(array $to): array
    {
        $i = Tenancy::current()->fresh();
        $own = $this->sms->ownRoute($i);
        $text = reset($to) ?: '';
        $each = $text === '' ? 0 : SmsSegments::billable($this->sms->compose($text, $own ?? $this->sms->universalRoute(), $i));
        $rate = Money::toPaisa($this->sms->rate());
        $balance = Money::toPaisa((string) $i->sms_balance);
        $n = count($to);
        return ['recipients' => $n, 'parts' => $each * $n, 'sample' => $text ?: null, 'own_route' => (bool) $own, 'enabled' => $own || $i->sms_universal_enabled,
            'cost' => $own ? null : Money::format($each * $n * $rate), 'balance' => $own ? null : Money::format($balance),
            'payable' => $own || $each * $rate === 0 ? $n : min($n, intdiv($balance, $each * $rate))];
    }

    public function send(array $d, int $by): SmsCampaign
    {
        if (!in_array(mb_strtolower(trim($d['confirm_word'])), self::WORDS, true)) throw ValidationException::withMessages(['confirm_word' => __('sms_emergency.type_word')]);
        [$body, $audience] = $this->checked($d);
        if (!empty($d['template_id'])) SmsTemplate::where('is_system', false)->findOrFail($d['template_id']);
        $e = $this->estimate($d);
        if (!$e['recipients'] && !$e['accounts']) throw new BusinessException('nobody to send to', 'sms_campaign_empty', 422);
        if (!$e['enabled']) throw new BusinessException('SMS is switched off for this institution', 'sms_disabled', 409);
        // a second tap, or the same request again after a lost answer, never sends the same alarm twice
        $once = 'sms-emergency:' . Tenancy::current()->id . ':' . sha1($body . json_encode($audience));
        if (!Cache::add($once, 1, 120)) throw new BusinessException('this message has just been sent', 'sms_emergency_repeated', 409);
        try {
            return $this->start(['title' => Str::limit($body, 100), 'template_id' => $d['template_id'] ?? null, 'body' => $body, 'audience' => $audience], $e, $by, 'sms_emergency.sent');
        } catch (\Throwable $x) {
            Cache::forget($once);
            throw $x;
        }
    }

    /** "all is well", once, to the phones and accounts of the first message. What had not gone of the first does not go any more. */
    public function allClear(SmsCampaign $first): SmsCampaign
    {
        return DB::transaction(function () use ($first) {
            $f = SmsCampaign::whereKey($first->id)->lockForUpdate()->first();
            if (isset($f->audience['after']) || $this->clearOf($f)) throw new BusinessException('the campaign has moved on', 'sms_campaign_state', 409);
            $text = $this->clearText();
            $e = $this->price(array_fill_keys($this->phonesOf($f->id), $text));
            if (!$e['enabled']) throw new BusinessException('SMS is switched off for this institution', 'sms_disabled', 409);
            if ($f->status === 'sending') $f->update(['status' => 'done', 'finished_at' => now(), 'failed_count' => max(0, $f->total_recipients - $f->sent_count)]);
            return $this->start(['title' => __('sms_emergency.clear_title'), 'body' => $text, 'audience' => $f->audience + ['after' => $f->id]], $e, (int) request()->user()->id, 'sms_emergency.all_clear');
        });
    }

    private function start(array $values, array $e, int $by, string $action): SmsCampaign
    {
        $c = SmsCampaign::create($values + ['kind' => 'emergency', 'status' => 'sending', 'scheduled_at' => now(), 'total_recipients' => $e['recipients'], 'segments_total' => $e['parts'], 'created_by' => $by]);
        AuditLog::record($action, $c, ['recipients' => $e['recipients'], 'parts' => $e['parts']]);
        RunSmsCampaignJob::dispatch($c->id, $c->institution_id)->afterCommit();
        return $c->fresh();
    }

    /** the start, in the queue: the SMS first, then the bell with its push. A bell problem stops no SMS. */
    public function run(SmsCampaign $c): void
    {
        if ($c->status !== 'sending') return;
        $after = $c->audience['after'] ?? null;
        $to = $after ? array_fill_keys($this->phonesOf($after), $c->body)
            : $this->audience->build($c->audience, $c->body, Tenancy::current(), $this->campaigns->locale(), askConsent: false)['to'];
        $c->update(['total_recipients' => count($to), 'segments_total' => $this->price($to)['parts']]);
        if (!$to) $c->update(['status' => 'done', 'finished_at' => now()]);
        foreach ($to as $phone => $text) SendCampaignSmsJob::dispatch($c->id, (string) $phone, $text, $c->institution_id)->onQueue('sms');
        try {
            $text = $this->audience->fill($c->body, Tenancy::current());
            app(Bell::class)->tell($this->audience->accounts($c->audience), 'emergency_alert', $after ? 'bell.emergency_clear' : 'bell.emergency_alert', ['text' => $text], [], "emergency:{$c->id}");
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function view(SmsCampaign $c): array
    {
        return $this->campaigns->view($c) + ['is_clear' => isset($c->audience['after'])];
    }

    /** the phones that got it and those that did not; and what an "all is well" would say and cost */
    public function report(SmsCampaign $c, ?string $status, int $page): array
    {
        $r = $this->campaigns->report($c, $status, $page);
        $r['data']['campaign'] = $this->view($c);
        if (!isset($c->audience['after'])) {
            $done = $this->clearOf($c);
            $r['data']['all_clear'] = ['sent_at' => $done?->created_at?->toIso8601String(), 'text' => $this->clearText()] + $this->price(array_fill_keys($this->phonesOf($c->id), $this->clearText()));
        }
        return $r;
    }

    private function clearOf(SmsCampaign $c): ?SmsCampaign { return SmsCampaign::where('kind', 'emergency')->where('audience->after', $c->id)->first(); }

    /** @return string[] every phone the message was tried on */
    private function phonesOf(int $id): array { return SmsLog::where('campaign_id', $id)->distinct()->pluck('to_phone')->all(); }

    /** the platform's sender adds the school's name by itself; the own API does not */
    private function clearText(): string
    {
        $text = __('sms_emergency.clear', [], $this->campaigns->locale());
        return $this->sms->ownRoute(Tenancy::current()) ? $this->audience->fill('{short_name}: ', Tenancy::current()) . $text : $text;
    }
}
