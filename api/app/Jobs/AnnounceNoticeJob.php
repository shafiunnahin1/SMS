<?php

namespace App\Jobs;

use App\Services\Notices\NoticeAnnouncer;
use App\Traits\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

// D365 BELL.1: a published notice is told to its audience, as the notice is when the job runs (deleted or moved to later = nothing)
class AnnounceNoticeJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 3;
    public array $backoff = [30, 120];

    public function __construct(public int $noticeId, int $institutionId)
    {
        $this->institutionId = $institutionId;
    }

    public function handle(NoticeAnnouncer $announcer): void
    {
        $announcer->announce($this->noticeId);
    }
}
