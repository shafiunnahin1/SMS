<?php

namespace App\Console\Commands;

use App\Services\Presence\PresenceReminder;
use App\Support\Tenancy;
use Illuminate\Console\Command;

// D383 (4), (13) WIFI.2
class PresenceRemind extends Command
{
    protected $signature = 'presence:remind';
    protected $description = 'Tell the people whose attendance phone is off or silent, once on a working day';

    public function handle(): int
    {
        Tenancy::each(fn () => app(PresenceReminder::class)->run());
        return self::SUCCESS;
    }
}
