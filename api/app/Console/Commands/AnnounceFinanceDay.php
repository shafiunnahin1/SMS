<?php

namespace App\Console\Commands;

use App\Services\Notifications\LedgerAnnouncer;
use App\Support\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

// D365 (4a) PUSH.3: every evening at 20:00 one count of the expenses and vouchers written since 20:00 the day before; no amounts
class AnnounceFinanceDay extends Command
{
    protected $signature = 'finance:daily-count';
    protected $description = 'Tell admins and accountants how many expenses and vouchers were written in the last day';

    public function handle(LedgerAnnouncer $announcer): int
    {
        $n = 0;
        $until = CarbonImmutable::now('Asia/Dhaka')->setTime(20, 0)->setTimezone(config('app.timezone'));
        Tenancy::each(function () use ($announcer, $until, &$n) { $n += (int) $announcer->daily($until); });
        $this->info("institutions told: {$n}");
        return self::SUCCESS;
    }
}
