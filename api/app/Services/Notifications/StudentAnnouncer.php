<?php

namespace App\Services\Notifications;

use App\Jobs\AnnounceSeatPlanJob;
use App\Models\{AcademicGroup, Batch, BookIssue, Exam, ExamAttempt, ExamSubject, HostelMessBill, HostelMessMonth, InstitutionEvent, Notice, NoticeReceipt, OnlineExam, Program, Student, YearStudent};
use App\Services\ExamService;
use App\Services\Fees\DueBlockService;
use App\Services\Notices\NoticeAudience;
use App\Support\Tenancy;
use Carbon\CarbonImmutable;

// D365 PUSH.3 (part 3): what the students and parents hear of results, online exams, seats, papers, promotion and the mess bill, and
// the reminders of the evening before. The rules of Announcer hold here too: queued after the commit, ten minutes of changes are one.
class StudentAnnouncer
{
    use FindsPeople;

    public function __construct(private Bell $bell) {}

    /** a published mark was corrected: no mark in the words, and nothing while the result is held back for dues, as at publishing */
    public function resultCorrected(Exam $exam, int $studentId): void
    {
        $s = Student::active()->find($studentId);
        if (!$s || app(DueBlockService::class)->isBlocked($s, 'result')) return;
        [$slot, $at] = $this->slot();
        $this->family($s, 'result_corrected', 'bell.result_corrected', ['exam' => $exam->name], "result-corrected:{$exam->id}:{$s->id}:{$slot}", ['exam_id' => $exam->id], $at);
    }

    /** the papers of an online exam are marked, or a mark given before was changed; where the result opens only after the exam, then */
    public function onlineExamGraded(ExamAttempt $a, OnlineExam $e): void
    {
        $wait = !$e->show_result_instantly && $e->end_time->isFuture() ? $e->end_time->copy()->addMinute() : null;
        $this->attempt($a, $e, 'graded', $wait);
    }

    public function onlineExamRestored(ExamAttempt $a, OnlineExam $e): void { $this->attempt($a, $e, 'restored'); }

    private function attempt(ExamAttempt $a, OnlineExam $e, string $what, ?\DateTimeInterface $at = null): void
    {
        if ($s = Student::find($a->student_id)) $this->family($s, "online_exam_{$what}", "bell.online_exam_{$what}", ['title' => $e->title], "online-exam-{$what}:{$a->id}:" . now()->getTimestamp(), ['online_exam_id' => $e->id], $at);
    }

    /** a published online exam has another start, end or length */
    public function onlineExamRetimed(OnlineExam $e): void
    {
        if ($e->end_time->isPast()) return;
        $this->bell->later($this->families($e->audience()->with('parents:id')->get()), 'online_exam_retimed', 'bell.online_exam_retimed', ['title' => $e->title, 'time' => $e->start_time->format('d/m/Y H:i')],
            ['online_exam_id' => $e->id], "online-exam-retimed:{$e->id}:" . now()->getTimestamp());
    }

    /** @param ?int $studentId one moved student, null = the whole plan; the job reads the seats when the ten minutes are over */
    public function seats(Exam $exam, ?int $studentId = null): void
    {
        [$slot, $at] = $this->slot();
        AnnounceSeatPlanJob::dispatch($exam->id, $studentId, $slot, (int) Tenancy::current()->id)->delay($at)->afterCommit();
    }

    /** @param 'certificate'|'tc' $kind */
    public function paperIssued(string $kind, int $id, Student $s): void
    {
        $this->family($s, 'certificate_issued', "bell.{$kind}_issued", [], "{$kind}:{$id}");
    }

    public function promoted(Student $s, Batch $to): void
    {
        $this->family($s, 'promotion', 'bell.promoted', ['class' => $to->label()], "promoted:{$s->id}:{$to->id}:" . today()->toDateString());
    }

    /** promoted to a class of the coming year; that it was a special promotion is not said */
    public function promotedToYear(YearStudent $y): void
    {
        $class = trim(Program::whereKey($y->program_id)->value('name') . ' ' . ($y->group_id ? AcademicGroup::whereKey($y->group_id)->value('name') : ''));
        if ($s = Student::find($y->student_id)) $this->family($s, 'promotion', 'bell.promoted', ['class' => $class], "year-promoted:{$y->id}:" . today()->toDateString());
    }

    /** the parents, for a bill above zero */
    public function messBills(HostelMessMonth $m): void
    {
        foreach (HostelMessBill::with(['student.user:id,name', 'student.parents:id'])->where('mess_month_id', $m->id)->where('kind', 'bill')->where('amount', '>', 0)->get() as $b) {
            if ($b->student) $this->bell->later($b->student->parents->modelKeys(), 'hostel_bill', 'bell.hostel_bill', ['name' => $this->name($b->student), 'month' => $m->month, 'amount' => $b->amount], ['student_id' => $b->student_id], "mess-bill:{$b->id}");
        }
    }

    // ── the evening before ──────────────────────────────────────────────────────────────────────────────────────────────────

    /** exams, events, books due and notices to confirm by tomorrow. @return int reminders */
    public function tomorrow(CarbonImmutable $day): int
    {
        $date = $day->toDateString();
        return $this->examsOn($date) + $this->eventsOn($date) + $this->booksDue($date) + $this->noticesDue($date);
    }

    private function examsOn(string $date): int
    {
        $n = 0;
        foreach (ExamSubject::with('subject:id,name')->where('exam_date', $date)->orderBy('start_time')->get() as $es) {
            $exam = Exam::find($es->exam_id);
            if (!$exam || $exam->status === 'published') continue;
            $ids = app(ExamService::class)->sitters($exam, $es, null)->pluck('student_id');
            $this->bell->later($this->families($this->students(fn ($q) => $q->whereIn('id', $ids))), 'exam_tomorrow', 'bell.exam_tomorrow', ['exam' => $exam->name, 'subject' => $es->subject?->name, 'time' => substr((string) $es->start_time, 0, 5) ?: '—'],
                ['exam_id' => $exam->id], "exam-tomorrow:{$es->id}:{$date}");
            $n++;
        }
        return $n;
    }

    /** an event entered today has just been told */
    private function eventsOn(string $date): int
    {
        $rows = InstitutionEvent::where('event_date', $date)->where('created_at', '<', today())->get();
        foreach ($rows as $e) $this->bell->later(app(Announcer::class)->eventAudience($e), 'event_tomorrow', 'bell.event_tomorrow', ['title' => $e->title], ['event_id' => $e->id], "event-tomorrow:{$e->id}:{$date}");
        return $rows->count();
    }

    private function booksDue(string $date): int
    {
        $rows = BookIssue::with('book:id,title')->where('status', 'issued')->where('due_date', $date)->get();
        foreach ($rows as $i) if ($s = Student::find($i->student_id)) $this->family($s, 'book_due', 'bell.book_due', ['title' => $i->book?->title], "book-due:{$i->id}:{$date}");
        return $rows->count();
    }

    /** those who have not confirmed a notice whose last day is tomorrow */
    private function noticesDue(string $date): int
    {
        $rows = Notice::where('require_ack', true)->where('ack_deadline', $date)->where('published_at', '<=', now())->get();
        foreach ($rows as $n) {
            $done = NoticeReceipt::where('notice_id', $n->id)->whereNotNull('acknowledged_at')->pluck('user_id')->all();
            $this->bell->later(array_values(array_diff(app(NoticeAudience::class)->recipients($n), $done)), 'notice_reminder', 'bell.notice_reminder', ['title' => $n->title], ['notice_id' => $n->id], "notice-reminder:{$n->id}:{$date}");
        }
        return $rows->count();
    }
}
