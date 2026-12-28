<?php

namespace App\Console\Commands;

use App\Services\ModuleGate;
use App\Services\Sms\SmsCampaigns;
use App\Support\Tenancy;
use Illuminate\Console\Command;

// D374 (5) CPL.2: every minute - the SMS campaigns whose time has come
class SmsDispatch extends Command
{
    protected $signature = 'sms:dispatch';
    protected $description = 'Start the SMS campaigns whose time has come';

    public function handle(ModuleGate $modules, SmsCampaigns $campaigns): int
    {
        $n = 0;
        Tenancy::each(function ($institution) use ($modules, $campaigns, &$n) {
            if ($modules->allows($institution, 'sms')) $n += $campaigns->sweep();
        });
        $this->info("{$n} campaign(s) started");
        return self::SUCCESS;
    }
}
