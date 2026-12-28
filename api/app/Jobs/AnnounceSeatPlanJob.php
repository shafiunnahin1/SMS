<?php

namespace App\Jobs;

use App\Models\{Exam, ExamSeatPlan, ExamSubject, Student};
use App\Services\Notifications\Bell;
use App\Traits\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

// D365 PUSH.3 (part 3): each student and the parents hear the own room and seat, as they are when the ten minutes of arranging are
// over; an exam deleted or held by then tells nobody.
class AnnounceSeatPlanJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 3;
    public array $backoff = [30, 120];

    /** @param ?int $studentId null = every student of the plan */
    public function __construct(public int $examId, public ?int $studentId, public int $slot, int $institutionId)
    {
        $this->institutionId = $institutionId;
    }

    public function handle(Bell $bell): void
    {
        $exam = Exam::find($this->examId);
        $last = ExamSubject::where('exam_id', $this->examId)->max('exam_date');
        if (!$exam || $exam->status === 'published' || ($last && substr((string) $last, 0, 10) < today()->toDateString())) return;
        $seats = ExamSeatPlan::where('exam_id', $exam->id)->when($this->studentId, fn ($q, $id) => $q->where('student_id', $id))->get()->keyBy('student_id');
        foreach (Student::active()->with(['user:id,name', 'parents:id'])->whereIn('id', $seats->keys())->get() as $s) {
            $seat = $seats[$s->id];
            $bell->tell([...array_filter([$s->user_id]), ...$s->parents->modelKeys()], 'seat_plan', 'bell.seat_plan', ['name' => $s->user?->name ?? $s->student_id, 'exam' => $exam->name, 'room' => $seat->room_name, 'seat' => $seat->seat_number],
                ['exam_id' => $exam->id, 'student_id' => $s->id], "seat:{$exam->id}:{$s->id}:{$this->slot}");
        }
    }
}
