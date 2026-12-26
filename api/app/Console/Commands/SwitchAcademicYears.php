<?php

namespace App\Console\Commands;

use App\Services\Academic\YearSwitchService;
use App\Support\Tenancy;
use Illuminate\Console\Command;

// D300 (4) AY.5: the daily academic year switch of every school / college
class SwitchAcademicYears extends Command
{
    protected $signature = 'academic:switch-years';
    protected $description = 'Make the next academic year current after the current one ends and enroll the waiting places that have a section';

    public function handle(YearSwitchService $switch): int
    {
        $sum = ['switched' => 0, 'enrolled' => 0, 'waiting' => 0, 'failed' => 0];
        Tenancy::each(function () use ($switch, &$sum) {
            $r = $switch->run();
            $sum['switched'] += (int) $r['switched'];
            foreach (['enrolled', 'waiting', 'failed'] as $k) $sum[$k] += $r[$k];
        });
        $this->info(collect($sum)->map(fn ($v, $k) => "$k=$v")->implode(' '));
        return self::SUCCESS;
    }
}
