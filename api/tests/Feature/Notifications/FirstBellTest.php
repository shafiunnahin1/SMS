<?php

namespace Tests\Feature\Notifications;

use App\Jobs\{AnnounceNoticeJob, AnnounceResultJob, NotifyAbsentParentsJob, SendBellJob, SendSmsJob};
use App\Models\{AdminPageGrant, FeeCategory, FeeInstallment, FinalResult, Institution, LeaveType, Notice, Result, ResultSheet, Teacher, User};
use App\Services\Fees\DueBlockService;
use App\Services\Hr\LeaveService;
use App\Services\Notifications\Bell;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D365 BELL.1: the first ten events reach the site bell of the right people of the same institution, once, whatever the SMS setting;
// nobody inactive, nobody of another institution, nothing for a module that is off; no mark and no reason in the text. (Homework,
// roll list and cover requests keep their own tests: HomeworkTest, RollListTest, SlotActionTest.)
class FirstBellTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    /** Run every queued bell job. Each call runs all of them again, so every count below also proves that a repeat adds nothing. */
    private function work(): void
    {
        $this->app['auth']->forgetGuards();   // a queue worker has nobody signed in
        foreach ([NotifyAbsentParentsJob::class, AnnounceNoticeJob::class, AnnounceResultJob::class, SendBellJob::class] as $class) {
            foreach (Queue::pushed($class) as $job) Tenancy::as(Institution::find($job->institutionId), fn () => $this->app->call([$job, 'handle']));
        }
    }

    /** titles and texts of one type in a user's bell, oldest first */
    private function bell(User $u, string $type): array
    {
        return $u->notifications()->reorder()->where('data->type', $type)->get()->map(fn ($n) => $n->data['title'] . ' | ' . $n->data['body'])->sort()->values()->all();
    }

    private function user(array $s, string $role, string $name): User
    {
        return User::create(['institution_id' => $s['i']->id, 'name' => $name, 'email' => "{$name}@example.test", 'password' => 'Secret@1234', 'role' => $role, 'is_active' => true]);
    }

    private function parentOf(array $s, string $phone): User
    {
        return User::where('institution_id', $s['i']->id)->where('phone', $phone)->sole();
    }

    private function sms(array $s, array $modes): void
    {
        $s['i']->forceFill(['settings' => array_replace($s['i']->fresh()->settings ?? [], ['sms_events' => $modes])])->save();
    }

    public function test_absence_goes_to_the_parents_of_each_absent_child_once_with_sms_off(): void
    {
        $this->travelTo('2026-11-15 10:00:00');
        $s = $this->school('bell-abs');
        $this->sms($s, ['attendance_absent' => 'off']);
        $mark = fn (string $batch, array $rows) => $this->api('POST', $s['host'], 'attendance', $s['admin'], ['batch_id' => $s[$batch]->id, 'date' => '2026-11-15',
            'records' => array_map(fn ($k, $v) => ['student_id' => $s[$k]->id, 'status' => $v], array_keys($rows), $rows)])->assertSuccessful();
        $mark('a', ['mine' => 'absent', 'other' => 'present']);
        $mark('b', ['sister' => 'absent']);
        $this->work();
        $this->work();
        $rows = $this->bell($s['parent'], 'attendance_absent');
        $this->assertCount(2, $rows, 'one for each absent child');
        $this->assertStringContainsString('Mine', $rows[0]);
        $this->assertStringContainsString('Sister', $rows[1]);
        $this->assertSame([], $this->bell($this->parentOf($s, '01711000002'), 'attendance_absent'), 'the child was present');
        Queue::assertNotPushed(SendSmsJob::class);
    }

    public function test_paid_and_due_fees_go_to_the_parents_with_sms_off(): void
    {
        $this->travelTo('2026-11-13 10:00:00');
        $s = $this->school('bell-fee');
        $this->sms($s, ['fee_paid' => 'off', 'fee_due_reminder' => 'off']);
        $acct = $this->makeUser($s['i'], 'accountant');
        Tenancy::as($s['i'], fn () => FeeCategory::create(['name' => 'ভর্তি ফি', 'amount' => 900, 'frequency' => 'once']));
        $line = collect($this->api('GET', $s['host'], "fees/dues?student_id={$s['mine']->id}", $acct)->json('data.lines'))->firstWhere('period', 'once');
        $items = $this->api('POST', $s['host'], 'fees/installments/plan', $acct, ['student_id' => $s['mine']->id, 'due_key' => $line['key'], 'installments' => 3, 'first_due_date' => '2026-11-15'])
            ->assertCreated()->json('data.items');
        $receipt = $this->api('POST', $s['host'], "fees/installments/{$items[0]['id']}/pay", $acct, ['payment_method' => 'cash'])->assertCreated()->json('data.receipt_no');
        $this->work();
        $paid = $this->bell($s['parent'], 'fee_paid');
        $this->assertCount(1, $paid);
        $this->assertStringContainsString($receipt, $paid[0]);
        $this->assertStringContainsString('300.00', $paid[0]);

        // two days before the second one, twice; then the day after it, twice
        foreach (['2026-12-13', '2026-12-14', '2026-12-16', '2026-12-17'] as $day) {
            $this->travelTo("{$day} 09:00:00");
            $this->artisan('installments:daily')->assertSuccessful();
        }
        $this->work();
        $due = $this->bell($s['parent'], 'fee_due_reminder');
        $this->assertCount(2, $due, 'one before, one overdue');
        $this->assertStringContainsString('15/12/2026', implode($due));
        $this->assertSame([], $this->bell($this->parentOf($s, '01711000002'), 'fee_due_reminder'));
        $this->assertNull(Tenancy::as($s['i'], fn () => FeeInstallment::find($items[1]['id'])->reminded_before_at), 'the SMS marks stay the SMS\'s own');
        Queue::assertNotPushed(SendSmsJob::class);
    }

    public function test_results_go_to_student_and_parents_without_a_mark_and_not_when_held_back(): void
    {
        $s = $this->school('bell-res');
        $exam = $this->exam($s);
        $sheet = Tenancy::as($s['i'], function () use ($s, $exam) {
            foreach (['mine' => 87, 'sister' => 61, 'other' => 73] as $k => $m) Result::create(['exam_id' => $exam, 'student_id' => $s[$k]->id, 'subject_id' => $s['bangla']->id, 'marks_obtained' => $m, 'grade' => 'A']);
            $sheet = ResultSheet::create(['program_id' => $s['p']->id, 'name' => 'Annual', 'rule' => [], 'status' => 'published', 'created_by' => $s['admin']->id]);
            FinalResult::create(['result_sheet_id' => $sheet->id, 'student_id' => $s['mine']->id, 'details' => []]);
            return $sheet->id;
        });
        $held = $s['other']->id;
        $this->partialMock(DueBlockService::class, fn ($m) => $m->shouldReceive('isBlocked')->andReturnUsing(fn ($student, $scope) => $scope === 'result' && $student->id === $held ? ['due' => 1] : null));

        AnnounceResultJob::dispatch('exam', $exam, $s['i']->id);   // still a draft: nobody
        $this->work();
        $this->assertSame([], $this->bell($s['parent'], 'result_published'));

        $this->api('POST', $s['host'], "exams/{$exam}/publish", $s['admin'])->assertOk();
        AnnounceResultJob::dispatch('sheet', $sheet, $s['i']->id);
        $this->work();
        $this->work();
        $parent = $this->bell($s['parent'], 'result_published');
        $this->assertCount(3, $parent, 'the exam for two children, the sheet for one');
        $this->assertDoesNotMatchRegularExpression('/87|61|৮৭|৬১/u', implode($parent));
        $this->assertCount(2, $this->bell($s['mine']->user, 'result_published'));
        $this->assertCount(1, $this->bell($s['sister']->user, 'result_published'));
        $this->assertSame([[], []], [$this->bell($s['other']->user, 'result_published'), $this->bell($this->parentOf($s, '01711000002'), 'result_published')], 'held back for dues');
    }

    public function test_a_notice_reaches_its_audience_once_at_its_time(): void
    {
        $this->travelTo('2026-11-15 10:00:00');
        $s = $this->school('bell-ntc');
        $far = $this->school('bell-far');
        $acct = $this->makeUser($s['i'], 'accountant');
        $staff = $this->user($s, 'institution_staff', 'Peon');
        $gone = $this->user($s, 'institution_staff', 'Gone');
        $gone->forceFill(['is_active' => false])->save();
        $post = fn (array $f) => $this->api('POST', $s['host'], 'notices', $s['admin'], $f + ['content' => 'Body'])->assertCreated()->json('data');
        $has = function (User $u) { return array_map(fn ($r) => explode(' | ', $r)[0], $this->bell($u, 'notice_new')); };

        $all = $post(['title' => 'All', 'target' => 'all']);
        $post(['title' => 'Staff', 'target' => 'staff', 'program_id' => $s['p']->id, 'content' => str_repeat('ক', 1000)]);
        $post(['title' => 'Class A', 'target' => 'parents', 'program_id' => $s['p']->id, 'batch_id' => $s['b']->id]);
        $this->work();
        $everyone = ['নোটিশ: All'];
        foreach (['admin', 'karimUser'] as $k) $this->assertSame($everyone, $has($s[$k]), $k);
        $this->assertSame($everyone, $has($s['mine']->user));
        $this->assertSame(['নোটিশ: All', 'নোটিশ: Class A'], $has($s['parent']), 'Sister is in B');
        $this->assertSame($everyone, $has($this->parentOf($s, '01711000002')));
        foreach ([$acct, $staff] as $u) $this->assertSame(['নোটিশ: All', 'নোটিশ: Staff'], $has($u));
        $this->assertSame([], $has($gone), 'an inactive account');
        foreach (['admin', 'karimUser', 'parent'] as $k) $this->assertSame([], $has($far[$k]), 'another institution');
        $this->assertGreaterThan(1000, mb_strlen($this->bell($staff, 'notice_new')[1]), 'staff have no notice page: the whole text is in the bell');

        $this->assertSame([$s['admin']->id, $s['admin']->id, $s['admin']->id], Tenancy::as($s['i'], fn () => \App\Models\AuditLog::where('action', 'notice.announced')->pluck('user_id')->all()), 'each told once, under its author');

        // a changed text tells nobody again; a wider audience tells only the new people
        $this->api('PUT', $s['host'], "notices/{$all['id']}", $s['admin'], ['content' => 'Other words'])->assertOk();
        $this->work();
        $this->assertSame($everyone, $has($s['karimUser']));

        // a future notice: at its own time, once; one deleted before that is never told
        $later = $post(['title' => 'Later', 'target' => 'teachers', 'published_at' => '2026-11-16T09:00:00+06:00']);
        $never = $post(['title' => 'Never', 'target' => 'teachers', 'published_at' => '2026-11-16T09:00:00+06:00']);
        $this->api('DELETE', $s['host'], "notices/{$never['id']}", $s['admin'])->assertOk();
        $this->artisan('notices:announce')->assertSuccessful();
        $this->work();
        $this->assertSame($everyone, $has($s['karimUser']), 'not before its time');
        $this->travelTo('2026-11-16 09:01:00');
        $this->artisan('notices:announce')->assertSuccessful();
        $this->work();
        $this->assertSame(['নোটিশ: All', 'নোটিশ: Later'], $has($s['karimUser']));
        $jobs = Queue::pushed(AnnounceNoticeJob::class)->count();
        $this->artisan('notices:announce')->assertSuccessful();
        $this->assertCount($jobs, Queue::pushed(AnnounceNoticeJob::class), 'a notice already told is not queued again');
        $this->assertNotNull($later['id']);

        // an old notice from before this feature is not announced late
        Tenancy::as($s['i'], fn () => Notice::create(['title' => 'Old', 'content' => 'x', 'target' => 'all', 'created_by' => $s['admin']->id, 'published_at' => now()->subDays(10)]));
        $this->artisan('notices:announce')->assertSuccessful();
        $this->assertCount($jobs, Queue::pushed(AnnounceNoticeJob::class));
    }

    public function test_who_reads_a_staff_notice_and_that_it_is_never_for_one_class(): void
    {
        $s = $this->school('bell-staff');
        $acct = $this->makeUser($s['i'], 'accountant');
        $n = $this->api('POST', $s['host'], 'notices', $s['admin'], ['title' => 'Staff', 'content' => 'x', 'target' => 'staff', 'program_id' => $s['p']->id, 'batch_id' => $s['a']->id])->assertCreated()->json('data');
        $row = Tenancy::as($s['i'], fn () => Notice::find($n['id']));
        $this->assertSame(['staff', null, null], [$row->target, $row->program_id, $row->batch_id]);
        $this->assertSame([$n['id']], array_column($this->api('GET', $s['host'], 'notices', $acct)->assertOk()->json('data'), 'id'));
        foreach (['karimUser', 'parent'] as $k) {
            $this->assertSame([], $this->api('GET', $s['host'], 'notices', $s[$k])->assertOk()->json('data'), $k);
            $this->api('GET', $s['host'], "notices/{$n['id']}", $s[$k])->assertNotFound();
        }
    }

    public function test_a_holiday_goes_to_all_six_roles(): void
    {
        $this->travelTo('2026-11-15 10:00:00');
        $s = $this->school('bell-hol');
        $people = ['admin' => $s['admin'], 'teacher' => $s['karimUser'], 'student' => $s['mine']->user, 'parent' => $s['parent'],
            'accountant' => $this->makeUser($s['i'], 'accountant'), 'institution_staff' => $this->makeUser($s['i'], 'institution_staff')];
        $this->api('POST', $s['host'], 'holidays', $s['admin'], ['title' => 'শীত', 'date' => '2026-12-24', 'end_date' => '2026-12-26', 'type' => 'institution'])->assertCreated();
        foreach ($people as $role => $u) $this->assertCount(1, $this->bell($u, 'holiday_new'), "{$role}: one row for the three days");
    }

    public function test_leave_goes_to_everyone_who_may_approve_it_and_the_answer_to_the_applicant(): void
    {
        $this->travelTo('2026-10-15 12:00:00');
        $s = $this->school('bell-leave');
        $grant = fn (User $u, string $page, string $access) => Tenancy::as($s['i'], fn () => AdminPageGrant::create(['user_id' => $u->id, 'page_key' => $page, 'access' => $access, 'granted_by' => $s['admin']->id]));
        $editor = $this->user($s, 'institution_staff', 'Editor');
        $viewer = $this->user($s, 'institution_staff', 'Viewer');
        $grant($editor, 'leave', 'edit');
        $grant($viewer, 'leave', 'view');
        $grant($s['karimUser'], 'leave', 'edit');   // the applicant may approve others' leave, and is not told of their own
        Tenancy::as($s['i'], function () use ($s) {
            $type = LeaveType::factory()->create();
            $svc = app(LeaveService::class);
            $ask = fn (string $day) => $svc->create(['user_id' => $s['karimUser']->id, 'leave_type_id' => $type->id, 'from_date' => $day, 'to_date' => $day, 'reason' => 'Private matter'], $s['karimUser'])->id;
            $yes = $ask('2026-10-20');
            $no = $ask('2026-10-21');
            $svc->transition($yes, 'approve', [], $s['admin']);
            $svc->transition($no, 'reject', ['reason' => 'Exam week'], $s['admin']);
        });
        $this->work();
        foreach ([$s['admin'], $editor] as $u) $this->assertCount(2, $this->bell($u, 'staff_leave'));
        foreach ([$viewer, $s['otherUser'], $s['parent']] as $u) $this->assertSame([], $this->bell($u, 'staff_leave'));
        $own = $this->bell($s['karimUser'], 'staff_leave');
        $this->assertCount(2, $own);
        $this->assertStringContainsString('নামঞ্জুর', implode($own));
        $this->assertDoesNotMatchRegularExpression('/Private|Exam week/', implode($own) . implode($this->bell($s['admin'], 'staff_leave')), 'never the reason');
    }

    public function test_the_bell_itself(): void
    {
        $s = $this->school('bell-one');
        $far = $this->school('bell-two');
        $off = $this->user($s, 'teacher', 'Off');
        $off->forceFill(['is_active' => false])->save();
        $s['karimUser']->forceFill(['locale' => 'en'])->save();
        $tell = fn (string $key) => app(Bell::class)->tell([$s['karimUser']->id, $s['karimUser']->id, $s['otherUser']->id, $off->id, $far['karimUser']->id], 'result_published', 'bell.result', ['name' => 'N', 'exam' => 'E'], ['student_id' => 1], $key);
        Tenancy::as($s['i'], fn () => $this->assertSame([2, 0, 2], [$tell('k1'), $tell('k1'), $tell('k2')], 'active, own institution, once per key'));
        $this->assertStringContainsString('Result', $this->bell($s['karimUser'], 'result_published')[0]);
        $this->assertStringContainsString('ফলাফল', $this->bell($s['otherUser'], 'result_published')[0]);
        $this->assertSame([], $this->bell($far['karimUser'], 'result_published'));

        $this->partialMock(\App\Services\ModuleGate::class, fn ($m) => $m->shouldReceive('allows')->andReturnUsing(fn ($i, $module) => $module !== 'exams'));
        Tenancy::as($s['i'], fn () => $this->assertSame(0, $tell('k3'), 'the module is off'));
    }
}
