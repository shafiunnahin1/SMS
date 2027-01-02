<?php

namespace App\Jobs;

use App\Exceptions\BusinessException;
use App\Models\{Institution, SmsCampaign, SmsLog};
use App\Services\Sms\SmsCampaigns;
use App\Services\{ConsentService, SmsService};
use App\Support\Tenancy;
use App\Traits\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

// D374 (5) CPL.2: one phone of a campaign. A gateway that refuses is asked again after 5, 15 and 60 minutes; every try has its own row
// in sms_logs. The rest of a cancelled campaign does not go, and what is left at 22:00 goes on at 07:00.
class SendCampaignSmsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public const RETRY_MINUTES = [5, 15, 60];

    public int $tries = 1;          // the retries are new jobs (see handle): a lost worker never sends the same SMS again

    public function __construct(public int $campaignId, public string $phone, public string $text, int $institutionId, public int $try = 1)
    {
        $this->institutionId = $institutionId;
        $this->onQueue('notifications');      // the last queue: a long campaign holds up no code, no absence SMS and no emergency message (CPL.3)
    }

    public function handle(SmsCampaigns $campaigns, SmsService $sms, ConsentService $consent): void
    {
        $c = SmsCampaign::find($this->campaignId);
        if (!$c || $c->status !== 'sending') return;
        $urgent = $c->kind === 'emergency';      // D374 (6): also at night, and whatever a guardian chose for ordinary SMS
        if (!$urgent && $campaigns->isQuiet(now())) { $this->again($campaigns->afterQuiet(now()), $this->try); return; }
        if (!$urgent && !$consent->allowsSms($this->phone)) { $this->refused($c, 'sms_refused'); $campaigns->tick($c, false); return; }
        try {
            $ok = $sms->send($this->phone, $this->text, $c->created_by, transactional: $urgent, campaignId: $c->id);
        } catch (BusinessException $e) {          // the wallet is empty or SMS was switched off: asking again changes nothing
            $this->refused($c, $e->errorCode);
            $campaigns->tick($c, false);
            return;
        }
        if (!$ok && $this->try <= count(self::RETRY_MINUTES)) { $this->again(now()->addMinutes(self::RETRY_MINUTES[$this->try - 1]), $this->try + 1); return; }
        $campaigns->tick($c, $ok);
    }

    public function failed(?\Throwable $e): void
    {
        $i = Institution::find($this->institutionId);
        if ($i) Tenancy::as($i, fn () => ($c = SmsCampaign::find($this->campaignId)) ? app(SmsCampaigns::class)->tick($c, false) : null);
    }

    private function again(\DateTimeInterface $at, int $try): void
    {
        self::dispatch($this->campaignId, $this->phone, $this->text, $this->institutionId, $try)->onQueue($this->queue)->delay($at);
    }

    private function refused(SmsCampaign $c, string $why): void
    {
        SmsLog::create(['to_phone' => $this->phone, 'message' => $this->text, 'status' => 'failed', 'segments' => 1, 'encoding' => 'gsm', 'cost' => '0.00', 'error' => $why,
            'sent_by' => $c->created_by, 'campaign_id' => $c->id]);
    }
}
