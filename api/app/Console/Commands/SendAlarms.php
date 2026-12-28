<?php

namespace App\Console\Commands;

use App\Services\Calendar\Alarms;
use App\Support\Tenancy;
use Illuminate\Console\Command;

// D386 (4) WAKE.1: once a week every phone gets the next 14 days, also when nothing has changed
class SendAlarms extends Command
{
    protected $signature = 'alarms:send';
    protected $description = 'Send every phone its list of morning alarms';

    public function handle(): int
    {
        Tenancy::each(fn () => app(Alarms::class)->changed());
        return self::SUCCESS;
    }
}
