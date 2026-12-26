<?php

namespace App\Services\Notifications;

use App\Jobs\AnnounceExamRoutineJob;
use App\Models\{AdminPageGrant, Batch, Exam, FeeReceiptCancellation, FeePayment, FeeWaiver, Homework, HostelAllocation, InstitutionDepartment, InstitutionEvent, Routine, SalaryAdvance, StaffMember, Student,
    StudentTransport, Teacher, TransportRoute, User, YearStudent};
use App\Models\{DepartmentMembership, Holiday, HostelRoom, PayrollRun};
use App\Support\{AdminPanel, Tenancy};
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

// D365 PUSH.3 (part 2): who hears of an event the bell did not know before, and with which words. Everything goes through the queue
// after the surrounding transaction has committed, so a rolled back event tells nobody. Several changes of one thing within ten
// minutes (a routine being typed in) are one message, sent when the ten minutes are over: `settled`.
class Announcer
{
    private const SETTLE_MINUTES = 10;

    /** an SMS wallet is low when it no longer pays for this many SMS (DECISIONS 2026-12-26) */
    public const LOW_SMS = 100;

    public function __construct(private Bell $bell) {}

    // ── exam routine, class routine ─────────────────────────────────────────────────────────────────────────────────────────

    /** The routine of an exam as the students know it: null until every subject has its date (the rule of the admit cards) and when
     *  the last paper is over */
    public function examRoutine(Exam $exam): ?string
    {
        $rows = \App\Models\ExamSubject::where('exam_id', $exam->id)->orderBy('id')->get();
        if ($rows->isEmpty() || $rows->contains(fn ($r) => !$r->exam_date)) return null;
        if ($rows->max(fn ($r) => $r->exam_date->toDateString()) < today()->toDateString()) return null;
        return $rows->map(fn ($r) => implode('|', [$r->subject_id, $r->exam_date->toDateString(), substr((string) $r->start_time, 0, 5), substr((string) $r->end_time, 0, 5), $r->room]))->implode("\n");
    }

    /** @param ?string $before examRoutine() before the save */
    public function examRoutineSaved(Exam $exam, ?string $before): void
    {
        $after = $this->examRoutine($exam);
        if ($after === $before || ($after === null && $before === null)) return;
        [$slot, $at] = $this->slot();
        AnnounceExamRoutineJob::dispatch($exam->id, $before === null ? 'published' : 'changed', $slot, (int) Tenancy::current()->id)->delay($at)->afterCommit();
    }

    /** call it before the exam is deleted */
    public function examCancelled(Exam $exam): void
    {
        if ($this->examRoutine($exam) === null) return;
        $this->bell->later($this->families($this->examStudents($exam)), 'exam_routine', 'bell.exam_cancelled', ['exam' => $exam->name], [], "exam-cancelled:{$exam->id}");
    }

    public function examStudents(Exam $exam): Collection
    {
        return $exam->batch_id ? $this->students(fn ($q) => $q->inBatch($exam->batch_id)) : $this->students(fn ($q) => $q->inProgram($exam->program_id));
    }

    /** the teachers whose own class was added, moved or taken away */
    public function routineChanged(?int ...$teacherIds): void
    {
        [$slot, $at] = $this->slot();
        foreach (Teacher::whereIn('id', array_filter($teacherIds))->whereNotNull('user_id')->get(['id', 'user_id']) as $t) {
            $this->bell->later([(int) $t->user_id], 'routine_changed', 'bell.routine_changed', [], [], "routine:{$t->id}:{$slot}", $at);
        }
    }

    // ── events and holidays ─────────────────────────────────────────────────────────────────────────────────────────────────

    /** @return int[] the people an event is for: the same people who see it in the calendar (InstitutionEvent::scopeFor) */
    public function eventAudience(InstitutionEvent $e): array
    {
        $to = [];
        $all = $e->target_audience === 'all';
        if ($all || $e->target_audience === 'teachers') $to = $this->staff($all ? ['admin', 'teacher', 'accountant', 'institution_staff'] : ['teacher']);
        if ($all || in_array($e->target_audience, ['students', 'parents'], true)) {
            $students = $this->students(fn ($q) => $e->program_ids ? $q->whereHas('enrollments', fn ($n) => $n->where('status', 'active')->whereIn('program_id', $e->program_ids)) : $q);
            $to = array_merge($to, $this->families($students, $e->target_audience !== 'parents', $e->target_audience !== 'students'));
        }
        return array_values(array_unique($to));
    }

    public function eventCreated(InstitutionEvent $e, array $to): void
    {
        if ($e->event_date->toDateString() < today()->toDateString()) return;
        $this->bell->later($to, 'event_notice', 'bell.event_new', $this->eventVars($e), ['event_id' => $e->id], "event:{$e->id}");
    }

    /** @param InstitutionEvent $old as it was; @param int[] $told its audience then */
    public function eventUpdated(InstitutionEvent $e, InstitutionEvent $old, array $told): void
    {
        $now = $this->eventAudience($e);
        $this->eventCreated($e, array_values(array_diff($now, $told)));   // people the change added
        $facts = fn (InstitutionEvent $x) => [$x->title, $x->event_date->toDateString(), substr((string) $x->start_time, 0, 5), substr((string) $x->end_time, 0, 5), $x->venue];
        if (max($e->event_date, $old->event_date)->toDateString() < today()->toDateString()) return;
        $gone = array_values(array_diff($told, $now));                    // for them it is no longer
        $this->bell->later($gone, 'event_notice', 'bell.event_cancelled', $this->eventVars($old), [], "event-gone:{$e->id}:" . now()->getTimestamp());
        if ($facts($e) !== $facts($old)) $this->bell->later(array_values(array_intersect($told, $now)), 'event_notice', 'bell.event_changed', $this->eventVars($e), ['event_id' => $e->id], "event-changed:{$e->id}:" . now()->getTimestamp());
    }

    public function eventCancelled(InstitutionEvent $e): void
    {
        if ($e->event_date->toDateString() < today()->toDateString()) return;
        $this->bell->later($this->eventAudience($e), 'event_notice', 'bell.event_cancelled', $this->eventVars($e), [], "event-cancelled:{$e->id}");
    }

    private function eventVars(InstitutionEvent $e): array
    {
        return ['title' => $e->title, 'date' => $e->event_date->format('d/m/Y')];
    }

    /** a holiday is one row per day, so taking back a week of them is one message; the calendar shows what is left */
    public function holidayChanged(Holiday $h, ?string $oldDate = null): void
    {
        if (max($h->date->toDateString(), (string) $oldDate) < today()->toDateString()) return;
        [$slot, $at] = $this->slot();
        $to = array_merge($this->families($this->students()), $this->staff(['admin', 'teacher', 'accountant', 'institution_staff']));
        $this->bell->later($to, 'holiday_new', 'bell.holiday_changed', ['title' => $h->title], [], 'holiday-changed:' . md5($h->title) . ":{$slot}", $at);
    }

    // ── money ───────────────────────────────────────────────────────────────────────────────────────────────────────────────

    /** approved or rejected; no amount and no reason */
    public function advanceDecided(SalaryAdvance $row): void
    {
        $who = ($row->payee_type === 'teacher' ? Teacher::class : StaffMember::class)::whereKey($row->payee_id)->value('user_id');
        if ($who) $this->bell->later([(int) $who], 'salary_advance', "bell.advance_{$row->status}", [], ['advance_id' => $row->id], "advance:{$row->id}:{$row->status}");
    }

    /** the parents; the receipt that takes its place comes as a payment message of its own */
    public function receiptCancelled(FeeReceiptCancellation $row): void
    {
        $s = Student::with(['user:id,name', 'parents:id'])->find(FeePayment::where('receipt_no', $row->receipt_no)->value('student_id'));
        if ($s) $this->bell->later($s->parents->modelKeys(), 'receipt_cancelled', 'bell.receipt_cancelled', ['name' => $this->name($s), 'receipt' => $row->receipt_no], ['student_id' => $s->id], "receipt-cancelled:{$row->id}");
    }

    public function waiverRequested(FeeWaiver $w): void
    {
        $this->bell->later($this->deciders('waivers', $w->requested_by), 'fee_waiver', 'bell.waiver_requested', ['name' => $this->name($w->student)], ['waiver_id' => $w->id, 'status' => 'requested'], "waiver:{$w->id}:requested");
    }

    /** the answer, to the person who asked */
    public function waiverDecided(FeeWaiver $w): void
    {
        if ($w->requested_by && (int) $w->requested_by !== (int) $w->approved_by) {
            $this->bell->later([(int) $w->requested_by], 'fee_waiver', "bell.waiver_{$w->status}", ['name' => $this->name($w->student)], ['waiver_id' => $w->id, 'status' => $w->status], "waiver:{$w->id}:{$w->status}");
        }
    }

    /** a reviewed payroll, or a list of teacher honoraria, waits for approval */
    public function payrollWaiting(PayrollRun $run, User $by): void
    {
        $this->bell->later($this->admins($by->id), 'payroll_waiting', 'bell.payroll_waiting', ['month' => $run->month], ['of' => 'payroll'], "payroll-waiting:{$run->id}:" . now()->getTimestamp());
    }

    public function payoutsWaiting(string $month, User $by): void
    {
        $this->bell->later($this->admins($by->id), 'payroll_waiting', 'bell.payouts_waiting', ['month' => $month], ['of' => 'payouts'], "payouts-waiting:{$month}:" . today()->toDateString());
    }

    /** @param int $before, $after wallet in paisa; told once, when it falls under the line */
    public function smsBalance(int $before, int $after, int $ratePaisa): void
    {
        $line = self::LOW_SMS * $ratePaisa;
        if ($before >= $line && $after < $line) $this->bell->later($this->admins(), 'sms_low', 'bell.sms_low', ['count' => self::LOW_SMS], [], 'sms-low:' . now()->getTimestamp());
    }

    // ── a student's place, a person's duty ──────────────────────────────────────────────────────────────────────────────────

    /** the teacher, at the first hand-in of the day */
    public function homeworkSubmitted(Homework $hw): void
    {
        $to = Teacher::whereKey($hw->teacher_id)->value('user_id');
        if ($to) $this->bell->later([(int) $to], 'homework_submitted', 'bell.homework_submitted', ['title' => $hw->title], ['homework_id' => $hw->id], "homework-in:{$hw->id}:" . today()->toDateString());
    }

    public function dutyGiven(DepartmentMembership $m): void
    {
        $this->bell->later([(int) $m->user_id], 'duty_new', 'bell.duty_new', ['department' => InstitutionDepartment::whereKey($m->department_id)->value('name')], [], "duty:{$m->id}:" . now()->getTimestamp());
    }

    public function sectionChanged(Student $s, Batch $to): void
    {
        $this->family($s, 'section_changed', 'bell.section_changed', ['section' => $to->name], "section:{$s->id}:{$to->id}:" . now()->getTimestamp());
    }

    /**
     * Places of a coming year: only somebody who has already been told a section by the published roll list hears of another one.
     *
     * @param Collection<int,YearStudent> $before the places as they were (id => place)
     */
    public function yearSectionsChanged(Collection $before): void
    {
        $moved = YearStudent::with(['batch:id,name', 'student.user:id,name', 'student.parents:id'])->whereIn('id', $before->modelKeys())->get()
            ->filter(fn ($p) => $p->batch && ($old = $before->firstWhere('id', $p->id)->batch_id) && (int) $old !== (int) $p->batch_id && $p->student);
        if ($moved->isEmpty()) return;
        $year = $moved->first()->academic_year_id;
        $people = fn ($p) => array_filter([$p->student->user_id, ...$p->student->parents->modelKeys()]);
        $told = \App\Support\Notified::users($moved->flatMap($people)->unique()->values()->all(), 'roll_published', 'academic_year_id', (int) $year);
        foreach ($moved as $p) {
            $this->bell->later(array_values(array_intersect($people($p), $told)), 'section_changed', 'bell.section_changed', ['name' => $this->name($p->student), 'section' => $p->batch->name],
                ['student_id' => $p->student_id], "year-section:{$p->id}:{$p->batch_id}:" . now()->getTimestamp());
        }
    }

    public function transport(StudentTransport $row): void
    {
        $s = Student::find($row->student_id);
        $route = TransportRoute::whereKey($row->route_id)->value('name');
        if ($s) $this->family($s, 'transport_seat', $row->ended_on ? 'bell.transport_ended' : 'bell.transport_assigned', ['route' => $route], "transport:{$row->id}:" . ($row->ended_on ? 'out' : 'in'));
    }

    public function hostel(HostelAllocation $row): void
    {
        $s = Student::find($row->student_id);
        $room = HostelRoom::with('hostel:id,name')->find($row->room_id);
        $out = $row->status === 'checked_out';
        if ($s) $this->family($s, 'hostel_seat', $out ? 'bell.hostel_out' : 'bell.hostel_in', ['hostel' => $room?->hostel?->name, 'room' => $room?->room_number], "hostel:{$row->id}:" . ($out ? 'out' : 'in'));
    }

    // ── once a day ──────────────────────────────────────────────────────────────────────────────────────────────────────────

    /** a greeting on the birthday; 29 February is kept on the 28th in other years. @return int students greeted */
    public function birthdays(CarbonImmutable $day): int
    {
        $days = [$day->format('m-d')];
        if ($days[0] === '02-28' && !$day->isLeapYear()) $days[] = '02-29';
        $n = 0;
        foreach (Student::active()->with(['user:id,name', 'parents:id'])->whereIn(\Illuminate\Support\Facades\DB::raw("DATE_FORMAT(date_of_birth, '%m-%d')"), $days)->lazyById() as $s) {
            $this->family($s, 'birthday', 'bell.birthday', [], "birthday:{$s->id}:{$day->year}");
            $n++;
        }
        return $n;
    }

    /**
     * The classes with students and no attendance today. Nothing on a holiday or the weekly holiday, and nothing for an institution
     * that has taken no attendance for two weeks: it does not keep it here. @return int classes missing
     */
    public function attendanceMissing(CarbonImmutable $day): int
    {
        $date = $day->toDateString();
        $weekly = data_get(Tenancy::current()->settings ?? [], 'hr.weekly_holidays');
        if (in_array($day->isoWeekday(), is_array($weekly) && $weekly ? array_map('intval', $weekly) : [5], true) || Holiday::where('date', $date)->exists()) return 0;
        if (!\App\Models\Attendance::where('date', '>=', $day->subDays(14)->toDateString())->exists()) return 0;
        $batches = Batch::with(['program:id,name', 'group:id,name'])->whereHas('activeEnrollments')
            ->whereNotIn('id', \App\Models\Attendance::where('date', $date)->whereNotNull('batch_id')->distinct()->select('batch_id'))->orderBy('program_id')->orderBy('name')->get();
        if ($batches->isEmpty()) return 0;
        $names = $batches->take(10)->map(fn ($b) => $b->label())->implode(', ') . ($batches->count() > 10 ? ' …' : '');
        $this->bell->later($this->deciders('attendance', null, false), 'attendance_missing', 'bell.attendance_missing', ['count' => $batches->count(), 'classes' => $names], ['date' => $date], "attendance-missing:{$date}");
        return $batches->count();
    }

    // ── who ─────────────────────────────────────────────────────────────────────────────────────────────────────────────────

    private function students(?\Closure $of = null): Collection
    {
        $q = Student::active()->with('parents:id');
        return ($of ? $of($q) : $q)->get(['id', 'user_id', 'institution_id']);
    }

    /** @return int[] user ids of the students and their parents */
    public function families(Collection $students, bool $self = true, bool $parents = true): array
    {
        return $students->flatMap(fn ($s) => [...($self && $s->user_id ? [(int) $s->user_id] : []), ...($parents ? $s->parents->modelKeys() : [])])->unique()->values()->all();
    }

    /** one message about one student, to the student and the parents; `name` is always at hand */
    private function family(Student $s, string $type, string $text, array $vars, string $key): void
    {
        $s->loadMissing(['user:id,name', 'parents:id']);
        $this->bell->later($this->families(collect([$s])), $type, $text, ['name' => $this->name($s)] + $vars, ['student_id' => $s->id], $key);
    }

    private function name(?Student $s): string { return (string) ($s?->user?->name ?? $s?->student_id); }

    /** @return int[] */
    private function staff(array $roles): array { return User::inTenant()->where('is_active', true)->whereIn('role', $roles)->pluck('id')->all(); }

    /** @return int[] */
    private function admins(?int $but = null): array { return array_values(array_diff($this->staff(['admin']), [$but])); }

    /** @return int[] the admins and whoever holds the page (to edit, when something is to be decided there) */
    private function deciders(string $page, ?int $but, bool $edit = true): array
    {
        $granted = User::inTenant()->where('is_active', true)->whereIn('role', AdminPanel::ROLES)
            ->whereIn('id', AdminPageGrant::where('page_key', $page)->when($edit, fn ($q) => $q->where('access', 'edit'))->select('user_id'))->pluck('id')->all();
        return array_values(array_diff([...$this->staff(['admin']), ...$granted], [$but]));
    }

    /** @return array{0:int,1:\Carbon\CarbonInterface} the running ten minutes and when they are over */
    private function slot(): array
    {
        $len = self::SETTLE_MINUTES * 60;
        $slot = intdiv(now()->getTimestamp(), $len);
        return [$slot, now()->setTimestamp(($slot + 1) * $len)];
    }
}
