<?php

namespace App\Jobs;

use App\Models\{Institution, SmsCampaign};
use App\Services\Fees\FeeReminders;
use App\Services\Sms\{SmsCampaigns, SmsEmergency};
use App\Support\Tenancy;
use App\Traits\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, MaxAttemptsExceededException};

// D374 (5) CPL.2: works out the people of one campaign and queues one SMS for each phone. Once only: a start that breaks stops the campaign.
class RunSmsCampaignJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 1;
    public int $timeout = 1800;      // the dues of a whole school are worked out one student at a time

    public function __construct(public int $campaignId, int $institutionId)
    {
        $this->institutionId = $institutionId;
        $this->onQueue('sms');
    }

    public function handle(SmsCampaigns $campaigns, SmsEmergency $emergency, FeeReminders $reminders): void
    {
        $c = SmsCampaign::find($this->campaignId);
        if ($c?->status !== 'sending') return;
        match ($c->kind) { 'emergency' => $emergency->run($c), 'reminder' => $reminders->run($c), default => $campaigns->run($c) };
    }

    public function failed(?\Throwable $e): void
    {
        // a long start is handed out a second time while the first still runs (the queue's retry_after): that is no failure
        if ($e instanceof MaxAttemptsExceededException) return;
        $i = Institution::find($this->institutionId);
        if ($i) Tenancy::as($i, fn () => ($c = SmsCampaign::find($this->campaignId)) ? app(SmsCampaigns::class)->stop($c, 'error') : null);
    }
}
