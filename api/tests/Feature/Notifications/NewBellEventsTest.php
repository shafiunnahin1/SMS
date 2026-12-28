<?php

namespace Tests\Feature\Notifications;

use App\Jobs\{AnnounceExamRoutineJob, SendBellJob, SendPushJob, SendSmsJob};
use App\Models\{AcademicYear, AdminPageGrant, Attendance, Batch, Exam, FeeCategory, FeePayment, FeeReceiptCancellation, FeeWaiver, Holiday, Homework, Hostel, HostelRoom, Institution, MobileDevice, Student, Subject, Teacher, TransportRoute, User, YearStudent};
use App\Notifications\GeneralNotification;
use App\Services\{EnrollmentService, SmsService};
use App\Services\Homework\SubmissionService;
use App\Services\Hostel\HostelService;
use App\Services\Notifications\Announcer;
use App\Services\Push\Push;
use App\Services\Transport\TransportService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Queue};
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D365 PUSH.3 (part 2): the events the bell did not know before reach the right people of the same institution, once, by nobody's SMS;
// a typed-in routine is one message; no reason and no amount in the words.
class NewBellEventsTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    private array $s;
    private array $done = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-15 10:00:00');   // a Sunday
        $this->s = $this->school('bell-new');
        $this->s['i']->forceFill(['enabled_modules' => ['hostel' => true, 'transport' => true]])->save();
    }

    /** run the queued bell jobs, all of them each time: a repeat must add nothing */
    private function work(): void
    {
        $this->app['auth']->forgetGuards();
        foreach ([AnnounceExamRoutineJob::class, SendBellJob::class] as $class) {
            foreach (Queue::pushed($class) as $job) Tenancy::as(Institution::find($job->institutionId), fn () => $this->app->call([$job, 'handle']));
        }
        Queue::assertNotPushed(SendSmsJob::class);
    }

    private function in(\Closure $fn): mixed
    {
        $this->actingAs($this->s['admin']);   // the audit log names who did it
        return Tenancy::as($this->s['i']->fresh(), $fn);
    }

    /** @return string[] "title | body" of one type, in the order they were written */
    private function bell(?User $u, string $type): array
    {
        return $u->notifications()->reorder('created_at')->where('data->type', $type)->get()->map(fn ($n) => $n->data['title'] . ' | ' . $n->data['body'])->all();
    }

    private function tally(array $users, string $type): array { return array_map(fn ($u) => count($this->bell($u, $type)), $users); }

    private function person(string $role, string $name): User
    {
        return User::create(['institution_id' => $this->s['i']->id, 'name' => $name, 'email' => "{$name}@example.test", 'password' => 'Secret@1234', 'role' => $role, 'is_active' => true]);
    }

    private function dates(int $exam, ?string $bangla, ?string $physics, string $room = '1'): void
    {
        $row = fn ($s, $d) => ['subject_id' => $s->id, 'full_marks' => 100, 'pass_marks' => 33, 'exam_date' => $d, 'start_time' => '10:00', 'end_time' => '13:00', 'room' => $room];
        $this->api('PUT', $this->s['host'], "exams/{$exam}/subjects", $this->s['admin'], ['subjects' => [$row($this->s['bangla'], $bangla), $row($this->s['physics'], $physics)]])->assertOk();
    }

    public function test_an_exam_routine_is_told_when_complete_when_it_changes_and_when_the_exam_goes(): void
    {
        $s = $this->s;
        $id = $this->exam($s);
        $this->dates($id, '2026-12-01', null);
        $this->work();
        $this->assertSame([], $this->bell($s['parent'], 'exam_routine'), 'not every subject has a date yet');
        $this->dates($id, '2026-12-01', '2026-12-03');
        $this->assertTrue(Queue::pushed(AnnounceExamRoutineJob::class)->last()->delay->gt(now()), 'waits for the end of the typing');
        $this->dates($id, '2026-12-01', '2026-12-04');                       // typed again within the ten minutes
        $this->work();
        $family = [$s['parent'], $s['mine']->user, $s['other']->user];
        $this->assertSame([1, 1, 1], $this->tally($family, 'exam_routine'));
        $this->assertSame(['পরীক্ষার রুটিন | "Half yearly" পরীক্ষার রুটিন তৈরি হয়েছে। ক্যালেন্ডারে তারিখ দেখুন।'], $this->bell($s['parent'], 'exam_routine'), 'one message for two children');
        $this->travel(15)->minutes();
        $this->dates($id, '2026-12-01', '2026-12-04');                       // saved without a change
        $this->work();
        $this->assertSame([1, 1, 1], $this->tally($family, 'exam_routine'));
        $this->dates($id, '2026-12-02', '2026-12-04');
        $this->work();
        $this->travel(15)->minutes();
        $this->api('DELETE', $s['host'], "exams/{$id}", $s['admin'])->assertSuccessful();
        $this->work();
        $rows = implode(' ', $this->bell($s['parent'], 'exam_routine'));
        foreach (['রুটিন বদলেছে', 'পরীক্ষা বাতিল হয়েছে'] as $t) $this->assertStringContainsString($t, $rows);
        $this->assertSame([3, 3, 3], $this->tally($family, 'exam_routine'));
        $this->assertSame([0, 0], $this->tally([$s['karimUser'], $s['admin']], 'exam_routine'));
        // an exam deleted before the message went out tells nobody
        $gone = $this->exam($s, 'Never held');
        $this->dates($gone, '2026-12-05', '2026-12-06');
        $this->in(fn () => Exam::find($gone)->update(['status' => 'published']));
        $this->work();
        $this->assertSame([3, 3, 3], $this->tally($family, 'exam_routine'));
    }

    public function test_a_teacher_hears_once_of_changes_of_the_own_class_routine(): void
    {
        $s = $this->s;
        [$karim, $other] = $this->in(fn () => [Teacher::where('employee_id', 'T-K')->first()->id, Teacher::where('employee_id', 'T-O')->first()->id]);
        $slot = fn (int $t, string $from, string $to) => ['program_id' => $s['p']->id, 'batch_id' => $s['a']->id, 'subject_id' => $s['bangla']->id, 'teacher_id' => $t, 'day_of_week' => 'sun', 'start_time' => $from, 'end_time' => $to, 'room_no' => '1'];
        $id = $this->api('POST', $s['host'], 'routines', $s['admin'], $slot($karim, '10:00', '10:40'))->assertCreated()->json('data.id');
        $this->api('POST', $s['host'], 'routines', $s['admin'], $slot($karim, '11:00', '11:40'))->assertCreated();
        $this->work();
        $this->assertSame([1, 0], $this->tally([$s['karimUser'], $s['otherUser']], 'routine_changed'), 'two new classes, one message');
        $this->travel(20)->minutes();
        $this->api('PUT', $s['host'], "routines/{$id}", $s['admin'], $slot($karim, '10:00', '10:40'))->assertOk();
        $this->work();
        $this->assertSame([1, 0], $this->tally([$s['karimUser'], $s['otherUser']], 'routine_changed'), 'nothing changed');
        $this->api('PUT', $s['host'], "routines/{$id}", $s['admin'], $slot($other, '10:00', '10:40'))->assertOk();
        $this->work();
        $this->assertSame([2, 1], $this->tally([$s['karimUser'], $s['otherUser']], 'routine_changed'), 'who lost it and who got it');
        $this->travel(20)->minutes();
        $this->api('DELETE', $s['host'], "routines/{$id}", $s['admin'])->assertOk();
        $this->work();
        $this->assertSame([2, 2], $this->tally([$s['karimUser'], $s['otherUser']], 'routine_changed'));
    }

    public function test_an_event_reaches_its_audience_and_a_change_or_an_end_those_told_before(): void
    {
        $s = $this->s;
        $clerk = $this->person('institution_staff', 'clerk');
        $everyone = [$s['admin'], $s['karimUser'], $clerk, $s['parent'], $s['mine']->user];
        $e = ['title' => 'Sports day', 'type' => 'sports', 'event_date' => '2026-12-10', 'target_audience' => 'all', 'venue' => 'Field'];
        $id = $this->api('POST', $s['host'], 'events', $s['admin'], $e)->assertCreated()->json('data.id');
        $this->api('POST', $s['host'], 'events', $s['admin'], ['title' => 'Old', 'event_date' => '2026-11-01'] + $e)->assertCreated();
        $this->work();
        $this->assertSame([1, 1, 1, 1, 1], $this->tally($everyone, 'event_notice'), 'the past one is not told');
        $this->api('PUT', $s['host'], "events/{$id}", $s['admin'], ['description' => 'Bring water'] + $e)->assertOk();
        $this->work();
        $this->assertSame([1, 1, 1, 1, 1], $this->tally($everyone, 'event_notice'), 'the date, time, place and name are the same');
        $this->travel(1)->minutes();
        $this->api('PUT', $s['host'], "events/{$id}", $s['admin'], ['event_date' => '2026-12-12'] + $e)->assertOk();
        $this->work();
        $this->assertSame([2, 2, 2, 2, 2], $this->tally($everyone, 'event_notice'));
        $this->assertStringContainsString('12/12/2026', $this->bell($s['parent'], 'event_notice')[1]);
        $this->travel(1)->minutes();
        $this->api('PUT', $s['host'], "events/{$id}", $s['admin'], ['event_date' => '2026-12-12', 'target_audience' => 'parents'] + $e)->assertOk();
        $this->work();
        $this->assertSame([3, 3, 3, 2, 3], $this->tally($everyone, 'event_notice'), 'no longer for the others');
        $this->travel(1)->minutes();
        $this->api('DELETE', $s['host'], "events/{$id}", $s['admin'])->assertOk();
        $this->work();
        $this->assertSame([3, 3, 3, 3, 3], $this->tally($everyone, 'event_notice'));
        // for one class only
        $o = $this->in(fn () => \App\Models\Program::create(['name' => 'Class 9'])->id);
        $this->api('POST', $s['host'], 'events', $s['admin'], ['target_audience' => 'students', 'program_ids' => [$o]] + $e)->assertCreated();
        $this->work();
        $this->assertSame([3, 3, 3, 3, 3], $this->tally($everyone, 'event_notice'));
        $this->api('POST', $s['host'], 'events', $s['admin'], ['target_audience' => 'students', 'program_ids' => [$s['p']->id]] + $e)->assertCreated();
        $this->work();
        $this->assertSame([3, 3, 3, 3, 4], $this->tally($everyone, 'event_notice'));
    }

    public function test_taking_back_a_week_of_holidays_is_one_message(): void
    {
        $s = $this->s;
        [$ids, $past] = $this->in(fn () => [array_map(fn ($d) => Holiday::create(['title' => 'শীতের ছুটি', 'date' => $d, 'type' => 'institution'])->id, ['2026-12-20', '2026-12-21', '2026-12-22']), Holiday::create(['title' => 'Past', 'date' => '2026-11-02', 'type' => 'institution'])->id]);
        $this->api('PUT', $s['host'], "holidays/{$ids[0]}", $s['admin'], ['title' => 'শীতের ছুটি', 'date' => '2026-12-20', 'description' => 'x'])->assertOk();
        $this->api('DELETE', $s['host'], "holidays/{$past}", $s['admin'])->assertOk();
        $this->work();
        $this->assertSame([0, 0], $this->tally([$s['parent'], $s['karimUser']], 'holiday_new'));
        $this->api('DELETE', $s['host'], "holidays/{$ids[1]}", $s['admin'])->assertOk();
        $this->api('DELETE', $s['host'], "holidays/{$ids[2]}", $s['admin'])->assertOk();
        $this->api('PUT', $s['host'], "holidays/{$ids[0]}", $s['admin'], ['title' => 'শীতের ছুটি', 'date' => '2026-12-19'])->assertOk();
        $this->work();
        $this->assertSame([1, 1, 1], $this->tally([$s['parent'], $s['karimUser'], $s['mine']->user], 'holiday_new'));
        $this->assertStringContainsString('শীতের ছুটি', $this->bell($s['parent'], 'holiday_new')[0]);
    }

    public function test_receipt_waiver_homework_and_sms_wallet(): void
    {
        $s = $this->s;
        $accountant = $this->makeUser($s['i'], 'accountant');
        $this->in(function () use ($s, $accountant) {
            $c = FeeCategory::create(['name' => 'Admission', 'amount' => '500', 'frequency' => 'once']);
            FeePayment::create(['student_id' => $s['mine']->id, 'fee_category_id' => $c->id, 'amount' => '500.00', 'paid_amount' => '500.00', 'receipt_no' => 'R-1', 'line_no' => 1, 'paid_at' => now(), 'payment_method' => 'cash', 'status' => 'paid', 'collected_by' => $s['admin']->id]);
            app(\App\Services\FeeReceiptCancelService::class)->cancel('R-1', 'secret reason', $s['admin']);
            $svc = app(\App\Services\Fees\FeeWaiverService::class);
            $ask = fn () => $svc->create(['student_id' => $s['other']->id, 'fee_category_id' => $c->id, 'period' => 'once', 'basis' => 'amount', 'value' => '77', 'reason' => 'secret reason'], $this->clerk ??= $this->person('institution_staff', 'desk'));
            [$w, $x] = [$ask(), null];
            $this->assertSame('pending', $w->status);
            $svc->approve($w, null, $s['admin']);
        });
        $this->work();
        $row = $this->bell($s['parent'], 'receipt_cancelled');
        $this->assertCount(1, $row);
        $this->assertStringContainsString('R-1', $row[0]);
        $this->assertSame([1, 0], $this->tally([$s['admin'], $accountant], 'fee_waiver'), 'who decides');
        $this->assertStringContainsString('মঞ্জুর হয়েছে', $this->bell($this->clerk, 'fee_waiver')[0]);
        foreach ([...$row, ...$this->bell($s['admin'], 'fee_waiver'), ...$this->bell($this->clerk, 'fee_waiver')] as $t) $this->assertDoesNotMatchRegularExpression('/secret|77|500/', $t);

        // homework: the first hand-in of a day only
        $hw = $this->in(fn () => Homework::create(['teacher_id' => Teacher::where('employee_id', 'T-K')->first()->id, 'program_id' => $s['p']->id, 'subject_id' => $s['bangla']->id, 'title' => 'Essay', 'due_date' => '2026-11-30']));
        $hand = fn (Student $st) => $this->in(fn () => app(SubmissionService::class)->submit($hw, $st, 'text', null));
        $hand($s['mine']);
        $hand($s['other']);
        $this->work();
        $this->assertSame([1, 0], $this->tally([$s['karimUser'], $s['otherUser']], 'homework_submitted'));
        $this->travel(1)->days();
        $hand($s['sister']);
        $this->work();
        $this->assertSame([2, 0], $this->tally([$s['karimUser'], $s['otherUser']], 'homework_submitted'));

        // the SMS wallet: once, when it falls under the line
        $line = Announcer::LOW_SMS * 40;
        $this->in(function () use ($line) {
            foreach ([[$line + 80, $line + 40], [$line + 40, $line], [$line, $line - 40], [$line - 40, $line - 80]] as [$from, $to]) app(Announcer::class)->smsBalance($from, $to, 40);
        });
        $this->work();
        $this->assertSame([1, 0, 0], $this->tally([$s['admin'], $accountant, $s['parent']], 'sms_low'));
    }

    private ?User $clerk = null;

    public function test_section_bus_and_hostel_go_to_the_student_and_parents(): void
    {
        $s = $this->s;
        $family = [$s['parent'], $s['mine']->user];
        $this->in(function () use ($s) {
            app(EnrollmentService::class)->transfer($s['mine']->enrollments()->where('status', 'active')->first(), $s['b'], []);
            [$r1, $r2] = [TransportRoute::create(['name' => 'Mirpur', 'monthly_fee' => '800']), TransportRoute::create(['name' => 'Uttara', 'monthly_fee' => '900'])];
            $t = app(TransportService::class);
            $t->assign($s['mine'], $r1, null, 'both');
            $t->assign($s['mine'], $r2, null, 'both');
            $t->unassign($s['mine']);
            $h = Hostel::create(['name' => 'Hall', 'type' => 'boys', 'total_rooms' => 2]);
            [$a, $b] = array_map(fn ($n) => HostelRoom::create(['hostel_id' => $h->id, 'room_number' => $n, 'capacity' => 2, 'monthly_fee' => '100']), ['101', '102']);
            $svc = app(HostelService::class);
            $svc->allocate($s['mine'], $a);
            $svc->checkout($svc->allocate($s['mine'], $b));
        });
        $this->work();
        foreach (['section_changed' => 1, 'transport_seat' => 3, 'hostel_seat' => 3] as $type => $n) {   // a move is one message
            $this->assertSame([$n, $n], $this->tally($family, $type), $type);
            $this->assertSame([0, 0], $this->tally([$s['other']->user, $s['admin']], $type));
        }
        $this->assertSame('শাখা বদল | Mine-এর নতুন শাখা: B।', $this->bell($s['parent'], 'section_changed')[0]);
    }

    public function test_a_next_year_section_is_told_only_to_those_who_know_the_old_one(): void
    {
        $s = $this->s;
        $move = fn (string $to) => $this->in(fn () => app(\App\Services\Academic\YearSectionService::class)->transfer($this->y, [$s['mine']->id, $s['other']->id], $this->sec[$to]->id));
        $this->in(function () use ($s) {
            $this->y = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31']);
            foreach (['a', 'b'] as $n) $this->sec[$n] = Batch::create(['program_id' => $s['p']->id, 'name' => "New {$n}", 'academic_year_id' => $this->y->id]);
            foreach (['mine', 'other'] as $k => $w) YearStudent::create(['academic_year_id' => $this->y->id, 'program_id' => $s['p']->id, 'student_id' => $s[$w]->id, 'source' => 'promotion', 'admitted_at' => '2026-11-01', 'roll_no' => $k + 1, 'batch_id' => $this->sec['a']->id]);
        });
        $move('b');
        $this->work();
        $this->assertSame([0, 0], $this->tally([$s['parent'], $s['mine']->user], 'section_changed'), 'the roll list is not published');
        $this->in(fn () => $s['parent']->notify(new GeneralNotification('R', 'R', 'roll_published', ['academic_year_id' => $this->y->id])));
        $move('a');
        $move('a');   // no change
        $this->work();
        $this->assertSame([1, 0, 0], $this->tally([$s['parent'], $s['mine']->user, $s['other']->user], 'section_changed'));
    }

    private ?AcademicYear $y = null;
    private array $sec = [];

    public function test_birthday_greeting_once_a_year_and_the_29th_of_february(): void
    {
        $s = $this->s;
        $this->in(function () use ($s) {
            $s['mine']->update(['date_of_birth' => '2012-02-29']);
            $s['other']->update(['date_of_birth' => '2012-02-28', 'status' => 'inactive']);
            $s['sister']->update(['date_of_birth' => '2013-03-01']);
        });
        $greet = function (string $day) { $this->travelTo("{$day} 08:00:00"); $this->artisan('birthdays:greet')->assertSuccessful(); $this->work(); };
        $all = fn () => $this->tally([$s['parent'], $s['mine']->user, $s['other']->user], 'birthday');
        $greet('2027-02-27');
        $this->assertSame([0, 0, 0], $all());
        $greet('2027-02-28');
        $greet('2027-02-28');
        $this->assertSame([1, 1, 0], $all());
        $this->assertStringContainsString('Mine', $this->bell($s['parent'], 'birthday')[0]);
        $this->assertDoesNotMatchRegularExpression('/2012|২০১২/', $this->bell($s['parent'], 'birthday')[0]);
        $greet('2028-02-28');
        $this->assertSame([1, 1, 0], $all(), 'a leap year has the day itself');
        $greet('2028-02-29');
        $this->assertSame([2, 2, 0], $all());
    }

    public function test_classes_without_attendance_once_a_day_to_admins_and_the_page_holders(): void
    {
        $s = $this->s;
        $holder = $this->person('institution_staff', 'holder');
        $plain = $this->person('institution_staff', 'plain');
        $this->in(fn () => AdminPageGrant::create(['user_id' => $holder->id, 'page_key' => 'attendance', 'access' => 'view', 'granted_by' => $s['admin']->id]));
        $run = function (string $day, string $opt = '') { $this->travelTo("{$day} 15:00:00"); $this->artisan('attendance:missing' . $opt)->assertSuccessful(); $this->work(); };
        $all = fn () => $this->tally([$s['admin'], $holder, $plain, $s['karimUser'], $s['parent']], 'attendance_missing');
        $run('2026-11-15');
        $this->assertSame([0, 0, 0, 0, 0], $all(), 'attendance is not kept here');
        $this->in(fn () => Attendance::create(['student_id' => $s['mine']->id, 'program_id' => $s['p']->id, 'batch_id' => $s['a']->id, 'date' => '2026-11-15', 'status' => 'present', 'taken_by' => $s['admin']->id]));
        $run('2026-11-15', ' --evening');
        $this->assertSame([0, 0, 0, 0, 0], $all(), 'a school is not told in the evening');
        $run('2026-11-15');
        $run('2026-11-15');
        $this->assertSame([1, 1, 0, 0, 0], $all());
        $this->assertStringContainsString('আজ 1টি ক্লাসের হাজিরা নেওয়া হয়নি: Class 10 — B', $this->bell($s['admin'], 'attendance_missing')[0]);
        $s['i']->forceFill(['settings' => array_replace($s['i']->fresh()->settings ?? [], ['hr' => ['weekly_holidays' => [5]]])])->save();   // D386 (1): Friday is no holiday by itself
        $run('2026-11-20');                                                   // Friday
        $this->in(fn () => Holiday::create(['title' => 'H', 'date' => '2026-11-16', 'type' => 'public']));
        $run('2026-11-16');
        $this->assertSame([1, 1, 0, 0, 0], $all());
    }

    public function test_new_duties_and_a_list_of_honoraria(): void
    {
        $s = $this->s;
        $clerk = $this->person('institution_staff', 'clerk');
        $second = $this->person('admin', 'second');
        $this->in(function () use ($s, $clerk) {
            $svc = app(\App\Services\DepartmentService::class);
            $d = $svc->create($s['admin'], ['name' => 'Office']);
            $duties = array_map(fn ($c) => $svc->createDuty($s['admin'], $d->id, ['code' => $c, 'name' => $c, 'permission_keys' => ['staff.report.dues']])->id, ['ONE', 'TWO']);
            $m = \App\Models\DepartmentMembership::create(['department_id' => $d->id, 'user_id' => $clerk->id, 'status' => 'active', 'created_by' => $s['admin']->id]);
            $svc->assignDuties($s['admin'], $m->id, ['duty_ids' => $duties]);
            $svc->assignDuties($s['admin'], $m->id, ['duty_ids' => $duties]);
            $svc->assignDuties($s['admin'], $m->id, ['duty_ids' => []]);
            $pay = app(\App\Services\Payouts\TeacherPayoutService::class);
            $pay->generate('2026-10', $s['admin']);      // nobody has a rate: nothing waits
            \App\Models\BatchTeacher::create(['batch_id' => $s['a']->id, 'teacher_id' => Teacher::where('employee_id', 'T-K')->first()->id, 'subject_id' => 0, 'pay_type' => 'fixed_monthly', 'pay_rate' => '3000.00']);
            $pay->generate('2026-11', $s['admin']);
            $pay->generate('2026-11', $s['admin']);
        });
        $this->work();
        $this->assertSame(['নতুন দায়িত্ব | Office বিভাগে আপনাকে নতুন দায়িত্ব দেওয়া হয়েছে।'], $this->bell($clerk, 'duty_new'), 'two duties, one message');
        $this->assertSame([0, 1], $this->tally([$s['admin'], $second], 'payroll_waiting'), 'not the one who made it');
        $this->assertStringNotContainsString('3000', $this->bell($second, 'payroll_waiting')[0]);
    }

    public function test_another_institution_hears_nothing_and_a_module_that_is_off_is_silent(): void
    {
        $o = $this->makeInstitution('bell-other');
        $strangers = [$this->makeUser($o, 'admin'), $this->makeUser($o, 'teacher'), $this->makeUser($o, 'parent')];
        $n = DB::table('notifications')->whereIn('notifiable_id', array_map(fn ($u) => $u->id, $strangers))->count();
        $s = $this->s;
        $body = ['title' => 'E', 'type' => 'sports', 'event_date' => '2026-12-10', 'target_audience' => 'all'];
        $this->api('POST', $s['host'], 'events', $s['admin'], $body)->assertCreated();
        $s['i']->forceFill(['enabled_modules' => ['academic_calendar' => false]])->save();
        $this->work();
        $this->assertSame([], $this->bell($s['parent'], 'event_notice'));
        $s['i']->forceFill(['enabled_modules' => []])->save();
        $this->work();
        $this->assertCount(1, $this->bell($s['parent'], 'event_notice'));
        $this->assertSame($n, DB::table('notifications')->whereIn('notifiable_id', array_map(fn ($u) => $u->id, $strangers))->count());
    }
}
