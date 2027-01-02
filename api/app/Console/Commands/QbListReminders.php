<?php

namespace App\Console\Commands;

use App\Services\Learner\ListReminder;
use App\Services\ModuleGate;
use App\Support\Tenancy;
use Illuminate\Console\Command;

// D387 (2) QBL.2: every minute - the reading times that have come
class QbListReminders extends Command
{
    protected $signature = 'qb:list-reminders';
    protected $description = 'Tell students about the question lists whose reading time has come';

    public function handle(ModuleGate $modules, ListReminder $reminder): int
    {
        $n = 0;
        Tenancy::each(function ($institution) use ($modules, $reminder, &$n) {
            if ($modules->allows($institution, 'question_bank')) $n += $reminder->sweep();
        });
        $this->info("{$n} student(s) told");
        return self::SUCCESS;
    }
}
