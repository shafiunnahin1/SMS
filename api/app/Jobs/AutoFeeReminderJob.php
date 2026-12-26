<?php

namespace App\Jobs;

use App\Services\Fees\{AutoFeeReminders, FeeReminders};
use App\Traits\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

// D377 (3) DUE.2: starts one automatic reminder run (AutoFeeReminders::due has seen to it that there is one for the day)
class AutoFeeReminderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 1;
    public int $timeout = 1800;

    public function __construct(int $institutionId, public string $day)
    {
        $this->institutionId = $institutionId;
        $this->onQueue('notifications');
    }

    public function handle(AutoFeeReminders $auto, FeeReminders $reminders): void
    {
        $s = AutoFeeReminders::settings();
        if ($s['on'] && !AutoFeeReminders::done($this->day)) $reminders->auto($auto->students(), $s['sms'] ? (int) $s['sms_days'] : null, $this->day);
    }
}
