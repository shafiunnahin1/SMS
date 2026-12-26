<?php

namespace App\Jobs;

use App\Models\SmsCampaign;
use App\Services\Fees\FeeReminders;
use App\Traits\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

// D377 DUE.1: the bell and push of one reminder run. Run again it tells nobody twice (Bell::tell).
class SendDueBellsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 3;
    public int $timeout = 1800;      // the dues of a whole school are worked out one student at a time

    public function __construct(public int $campaignId, int $institutionId)
    {
        $this->institutionId = $institutionId;
        $this->onQueue('notifications');
    }

    public function handle(FeeReminders $reminders): void
    {
        if ($c = SmsCampaign::find($this->campaignId)) $reminders->tell($c);
    }
}
