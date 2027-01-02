<?php

namespace App\Jobs;

use App\Models\AcademicYear;
use App\Services\Academic\YearSwitchService;
use App\Traits\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

// D399 YR.1: after the admin confirmed, the places of one class move; a place already taken is skipped, so a second run is harmless
class MoveYearPlacesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 3;
    public array $backoff = [30, 120];

    public function __construct(public int $yearId, public int $programId, int $institutionId)
    {
        $this->institutionId = $institutionId;
    }

    public function handle(YearSwitchService $switch): void
    {
        $year = AcademicYear::find($this->yearId);
        if ($year && $year->is_current && !$year->needs_move_confirm) $switch->take($year, $this->programId);
    }
}
