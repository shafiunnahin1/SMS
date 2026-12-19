<?php

namespace App\Console\Commands;

use App\Models\DevicePunch;
use App\Support\Tenancy;
use Illuminate\Console\Command;

// D249 ADV.2 (attendance-devices.md section 5): 90 days after a punch is settled its raw JSON is removed; the row (who, when) stays
class DevicesPrune extends Command
{
    public const DAYS = 90;
    protected $signature = 'devices:prune';
    protected $description = 'Remove the raw JSON of settled device punches older than 90 days';

    public function handle(): int
    {
        $n = 0;
        Tenancy::each(function () use (&$n) {
            $n += DevicePunch::whereIn('status', ['processed', 'duplicate', 'ignored'])->whereNotNull('raw')
                ->where('punched_at', '<', now()->utc()->subDays(self::DAYS)->format('Y-m-d H:i:s'))->update(['raw' => null]);
        });
        $this->info("pruned {$n}");
        return self::SUCCESS;
    }
}
