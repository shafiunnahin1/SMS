<?php

namespace App\Console\Commands;

use App\Services\Notifications\Announcer;
use App\Support\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

// D365 (4a) PUSH.3: every morning at 08:00 the active students whose birthday it is, and their parents, get a greeting in the bell
class BirthdayGreet extends Command
{
    protected $signature = 'birthdays:greet';
    protected $description = 'Greet the students whose birthday is today, and their parents';

    public function handle(Announcer $announcer): int
    {
        $n = 0;
        Tenancy::each(function () use ($announcer, &$n) { $n += $announcer->birthdays(CarbonImmutable::today()); });
        $this->info("birthday greetings: {$n}");
        return self::SUCCESS;
    }
}
