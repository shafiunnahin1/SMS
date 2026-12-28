<?php

namespace App\Console\Commands;

use App\Models\Institution;
use App\Services\ModuleGate;
use App\Services\Notifications\Announcer;
use App\Support\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

// D365 (4a) PUSH.3: one message a day with the classes nobody took attendance for. Schools and colleges at 15:00; coaching centres and
// private batches teach in the evening, so theirs comes at 21:00 (--evening).
class AttendanceMissing extends Command
{
    protected $signature = 'attendance:missing {--evening : coaching centres and private batches}';
    protected $description = 'Tell the admins once a day which classes have no attendance';

    public function handle(Announcer $announcer, ModuleGate $modules): int
    {
        $types = $this->option('evening') ? ['coaching', 'private_batch'] : ['school', 'college'];
        $n = 0;
        Tenancy::each(function (Institution $i) use ($announcer, $modules, $types, &$n) {
            if (in_array($i->institution_type, $types, true) && $modules->allows($i, 'attendance')) $n += $announcer->attendanceMissing(CarbonImmutable::today());
        });
        $this->info("classes without attendance: {$n}");
        return self::SUCCESS;
    }
}
