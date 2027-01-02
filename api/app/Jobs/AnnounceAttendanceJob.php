<?php

namespace App\Jobs;

use App\Models\{Attendance, Batch, Student};
use App\Services\Notifications\Bell;
use App\Traits\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

// D365 (4a) PUSH.3: the parents hear that the child is present or late. Bell and push only, never an SMS. Only students whose status
// just became that are in the list; one corrected again before the job runs is left out.
class AnnounceAttendanceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 3;
    public array $backoff = [30, 120];

    /** @param array<int,string> $statuses student id => present|late; $moment: when it was saved, so a repeated job adds nothing */
    public function __construct(public array $statuses, public string $date, public int $batchId, public int $moment, int $institutionId)
    {
        $this->institutionId = $institutionId;
    }

    public function handle(Bell $bell): void
    {
        if (!$batch = Batch::find($this->batchId)) return;
        $now = Attendance::where('batch_id', $batch->id)->where('date', $this->date)->whereIn('student_id', array_keys($this->statuses))->pluck('status', 'student_id');
        $when = \Carbon\Carbon::parse($this->date)->format('d/m/Y');
        foreach (Student::with(['user:id,name', 'parents:id'])->whereIn('id', array_keys($this->statuses))->get() as $s) {
            $status = $this->statuses[$s->id];
            if ($now->get($s->id) !== $status) continue;
            $bell->tell($s->parents->modelKeys(), "attendance_{$status}", "bell.{$status}", ['name' => $s->user?->name ?? $s->student_id, 'date' => $when, 'batch' => \App\Support\SectionName::title($batch)],
                ['student_id' => $s->id, 'date' => $this->date], "{$status}:{$batch->id}:{$this->date}:{$s->id}:{$this->moment}");
        }
    }
}
