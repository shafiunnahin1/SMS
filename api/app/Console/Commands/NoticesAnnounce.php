<?php

namespace App\Console\Commands;

use App\Services\ModuleGate;
use App\Services\Notices\NoticeAnnouncer;
use App\Support\Tenancy;
use Illuminate\Console\Command;

// D365 BELL.1: every minute - a notice written for a later time is told to its audience when that time comes, once
class NoticesAnnounce extends Command
{
    protected $signature = 'notices:announce';
    protected $description = 'Tell people about notices whose publish time has come';

    public function handle(ModuleGate $modules, NoticeAnnouncer $announcer): int
    {
        $n = 0;
        Tenancy::each(function ($institution) use ($modules, $announcer, &$n) {
            if ($modules->allows($institution, 'notices')) $n += $announcer->sweep();
        });
        $this->info("{$n} notice(s) announced");
        return self::SUCCESS;
    }
}
