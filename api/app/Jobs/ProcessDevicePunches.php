<?php

namespace App\Jobs;

use App\Services\Devices\DevicePunchProcessor;
use App\Traits\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

// D249 ADV.2: the institution's pending device punches -> attendance (attendance-devices.md section 4). Idempotent: a punch is
// processed once (row lock + status), so a second copy of the job finds nothing pending.
class ProcessDevicePunches implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public function __construct(int $institutionId)
    {
        $this->institutionId = $institutionId;
    }

    public function handle(DevicePunchProcessor $processor): void
    {
        $processor->processPending();
    }
}
