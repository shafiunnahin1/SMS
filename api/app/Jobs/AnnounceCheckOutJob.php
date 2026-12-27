<?php

namespace App\Jobs;

use App\Models\{StaffMember, Teacher};
use App\Services\Notifications\PresenceAnnouncer;
use App\Services\Presence\PresenceDay;
use App\Traits\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

// D383 (6) WIFI.1: every punch on an attendance device moves the check-out, so the person is told a quarter of an hour later, and only when it was the last one
class AnnounceCheckOutJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public const WAIT_MINUTES = 15;

    public function __construct(public string $type, public int $payeeId, public string $date, public string $time, int $institutionId) { $this->institutionId = $institutionId; }

    public function handle(PresenceAnnouncer $news): void
    {
        $payee = $this->type === 'teacher' ? Teacher::find($this->payeeId) : StaffMember::find($this->payeeId);
        $row = PresenceDay::model($this->type)::where($this->type . '_id', $this->payeeId)->whereDate('date', $this->date)->first();
        if ($payee && $row && $row->marked_by === null && $row->getRawOriginal('check_out') === $this->time) $news->checkedOut($this->type, $payee, $this->date, $this->time);
    }
}
