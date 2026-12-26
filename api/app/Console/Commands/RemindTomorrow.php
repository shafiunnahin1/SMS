<?php

namespace App\Console\Commands;

use App\Services\Notifications\StudentAnnouncer;
use App\Support\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

// D365 (4a) PUSH.3: every evening at 18:30 a reminder of tomorrow's exams and events, of books due and of notices to confirm by tomorrow
class RemindTomorrow extends Command
{
    protected $signature = 'reminders:tomorrow';
    protected $description = 'Bell reminders of what is due tomorrow';

    public function handle(StudentAnnouncer $announcer): int
    {
        $n = 0;
        Tenancy::each(function () use ($announcer, &$n) { $n += $announcer->tomorrow(CarbonImmutable::tomorrow()); });
        $this->info("reminders: {$n}");
        return self::SUCCESS;
    }
}
