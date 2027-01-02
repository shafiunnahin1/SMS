<?php

namespace App\Console\Commands;

use App\Services\Academic\YearSwitchService;
use App\Support\Tenancy;
use Illuminate\Console\Command;

// D300 (4) AY.5, D399 YR.1: the hourly academic year switch of every school / college
class SwitchAcademicYears extends Command
{
    protected $signature = 'academic:switch-years';
    protected $description = 'Make the next academic year current after the current one ends and enroll the promoted places';

    public function handle(YearSwitchService $switch): int
    {
        $sum = ['switched' => 0, 'enrolled' => 0, 'waiting' => 0, 'failed' => 0];
        Tenancy::each(function () use ($switch, &$sum) {
            try {
                $r = $switch->run();
            } catch (\Throwable $e) {   // one institution's trouble never stops the others
                \Illuminate\Support\Facades\Log::warning('year switch failed', ['institution' => Tenancy::current()?->id, 'error' => $e::class]);
                $sum['failed']++;
                return;
            }
            $sum['switched'] += (int) $r['switched'];
            foreach (['enrolled', 'waiting', 'failed'] as $k) $sum[$k] += $r[$k];
        });
        $this->info(collect($sum)->map(fn ($v, $k) => "$k=$v")->implode(' '));
        return self::SUCCESS;
    }
}
