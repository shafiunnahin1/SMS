<?php

namespace App\Console\Commands;

use App\Services\Fees\AutoFeeReminders;
use App\Services\ModuleGate;
use App\Support\Tenancy;
use Illuminate\Console\Command;

// D377 (3) DUE.2: every five minutes - the automatic reminders of unpaid fees whose day and hour have come
class FeesRemind extends Command
{
    protected $signature = 'fees:remind';
    protected $description = 'Start the automatic reminders of unpaid fees';

    public function handle(ModuleGate $modules, AutoFeeReminders $auto): int
    {
        $n = 0;
        Tenancy::each(function ($institution) use ($modules, $auto, &$n) {
            if ($modules->allows($institution, 'fees') && $auto->due()) $n++;
        });
        $this->info("{$n} reminder(s) started");
        return self::SUCCESS;
    }
}
