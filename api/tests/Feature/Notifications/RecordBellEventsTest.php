<?php

namespace Tests\Feature\Notifications;

use App\Jobs\{AnnounceSeatPlanJob, RunImportJob, SendBellJob, SendSmsJob};
use App\Models\{AcademicYear, AdminPageGrant, Batch, Book, BookIssue, Exam, ExamAttempt, FeeCategory, FeePayment, Hostel, HostelMessBill, HostelMessMonth, ImportJob, Institution, InstitutionDomain, InstitutionEvent, InventoryItem, Notice, NoticeReceipt, OnlineExam, OnlinePayment, Program, Student, TrainingProgram, TeacherTraining, Teacher, User};
use App\Notifications\GeneralNotification;
use App\Services\Academic\YearStudentService;
use App\Services\Auth\LoginService;
use App\Services\Documents\{PromotionService, TcService};
use App\Services\{FeeRefundService, ImportService, InventoryService};
use App\Services\Notifications\{OfficeAnnouncer, StudentAnnouncer};
use App\Services\Push\Push;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Queue};
use Illuminate\Support\Str;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D365 PUSH.3 (part 3): the events found in the list of everything the system records reach the right people of the same institution,
// once, without an SMS of their own; no mark, reason or amount where the decision forbids it.
class RecordBellEventsTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    private array $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-15 10:00:00');   // a Sunday
        $this->s = $this->school('bell-more');
        $this->s['i']->forceFill(['enabled_modules' => null])->save();
    }

    /** run the queued bell jobs, all of them each time: a repeat must add nothing */
    private function work(): void
    {
        $this->app['auth']->forgetGuards();
        foreach ([AnnounceSeatPlanJob::class, SendBellJob::class] as $class) {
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

    public function test_a_corrected_result_is_told_without_the_mark(): void
    {
        $s = $this->s;
        $id = $this->exam($s);
        $this->in(fn () => \App\Models\Result::create(['exam_id' => $id, 'student_id' => $s['mine']->id, 'subject_id' => $s['bangla']->id, 'marks_obtained' => 41, 'grade' => 'C']));
        $r = $this->in(fn () => \App\Models\Result::where('exam_id', $id)->where('subject_id', $s['bangla']->id)->first()->id);
        $this->api('PUT', $s['host'], "results/{$r}", $s['admin'], ['marks_obtained' => 42])->assertOk();
        $this->work();
        $this->assertSame([], $this->bell($s['parent'], 'result_corrected'), 'not published yet');
        $this->in(fn () => Exam::find($id)->forceFill(['status' => 'published'])->save());
        $this->api('PUT', $s['host'], "results/{$r}", $s['admin'], ['marks_obtained' => 42])->assertOk();   // the same mark
        $this->api('PUT', $s['host'], "results/{$r}", $s['admin'], ['marks_obtained' => 77])->assertOk();
        $this->api('PUT', $s['host'], "results/{$r}", $s['admin'], ['marks_obtained' => 78])->assertOk();   // within the ten minutes
        $this->work();
        $this->assertSame(['ফলাফল সংশোধন | Mine-এর "Half yearly" ফলাফলে সংশোধন হয়েছে। নতুন ফলাফল দেখুন।'], $this->bell($s['parent'], 'result_corrected'));
        $this->assertSame([1, 0, 0], $this->tally([$s['mine']->user, $s['other']->user, $s['karimUser']], 'result_corrected'));
    }

    public function test_an_online_exam_that_is_marked_moved_or_restored(): void
    {
        $s = $this->s;
        $body = ['program_id' => $s['p']->id, 'subject_id' => $s['bangla']->id, 'title' => 'Quiz', 'duration_minutes' => 30, 'start_time' => '2026-11-16 10:00:00', 'end_time' => '2026-11-16 12:00:00'];
        $id = $this->api('POST', $s['host'], 'online-exams', $s['admin'], $body)->assertCreated()->json('data.id');
        $q = $this->api('POST', $s['host'], "online-exams/{$id}/questions", $s['admin'], ['question' => 'Why?', 'type' => 'short_answer', 'correct_answer' => 'So', 'marks' => 5])->assertCreated()->json('data.id');
        $this->api('PUT', $s['host'], "online-exams/{$id}", $s['admin'], ['start_time' => '2026-11-16 09:30:00'])->assertOk();   // a draft
        $this->api('POST', $s['host'], "online-exams/{$id}/publish", $s['admin'])->assertOk();
        $this->api('PUT', $s['host'], "online-exams/{$id}", $s['admin'], ['title' => 'Quiz 1'])->assertOk();
        $this->work();
        $family = [$s['parent'], $s['mine']->user, $s['other']->user];
        $this->assertSame([0, 0, 0], $this->tally($family, 'online_exam_retimed'));
        $this->api('PUT', $s['host'], "online-exams/{$id}", $s['admin'], ['start_time' => '2026-11-16 11:00:00'])->assertOk();
        $this->work();
        $this->assertSame(['অনলাইন পরীক্ষার সময় বদল | "Quiz 1" পরীক্ষার সময় বদলেছে। শুরু: 16/11/2026 11:00।'], $this->bell($s['parent'], 'online_exam_retimed'));
        $this->assertSame([1, 1, 1], $this->tally($family, 'online_exam_retimed'));

        $this->travelTo('2026-11-16 11:30:00');
        $a = $this->in(fn () => ExamAttempt::forceCreate(['online_exam_id' => $id, 'student_id' => $s['mine']->id, 'status' => 'submitted', 'started_at' => now(), 'submitted_at' => now(), 'answers' => ['q' => [(string) $q => ['a' => 'So']]]])->id);
        $grade = fn (int $m) => $this->api('PATCH', $s['host'], "exam-attempts/{$a}/grade", $s['admin'], ['marks' => [$q => $m]])->assertOk();
        $grade(4);
        $job = Queue::pushed(SendBellJob::class)->last();
        $this->assertSame(['online_exam_graded', '2026-11-16 12:01:00'], [$job->type, $job->delay->format('Y-m-d H:i:s')], 'when the result opens');
        $grade(4);                                                           // nothing new
        $this->travel(2)->minutes();
        $this->api('PATCH', $s['host'], "exam-attempts/{$a}/cancel", $s['admin'], ['reason' => 'Mistake'])->assertOk();
        $this->api('PATCH', $s['host'], "exam-attempts/{$a}/restore", $s['admin'])->assertOk();
        $this->work();
        $this->assertSame(['অনলাইন পরীক্ষা | Mine-এর "Quiz 1" পরীক্ষার খাতা দেখা শেষ। ফল দেখুন।'], $this->bell($s['parent'], 'online_exam_graded'));
        $this->assertSame([[1, 1, 0], [1, 1, 0]], [$this->tally($family, 'online_exam_graded'), $this->tally($family, 'online_exam_restored')]);
    }

    public function test_each_student_hears_the_own_seat_as_it_is_at_the_end(): void
    {
        $s = $this->s;
        $id = $this->exam($s);
        $this->api('POST', $s['host'], "exams/{$id}/seat-plan/generate", $s['admin'], ['rooms' => [['name' => 'Hall', 'capacity' => 9]]])->assertCreated();
        $this->assertTrue(Queue::pushed(AnnounceSeatPlanJob::class)->last()->delay->gt(now()));
        $this->api('PUT', $s['host'], "exams/{$id}/seat-plan/{$s['mine']->id}", $s['admin'], ['room_name' => 'Hall', 'seat_number' => '9'])->assertOk();
        $this->work();
        $this->assertSame(['পরীক্ষার আসন | Mine-এর "Half yearly" পরীক্ষার আসন: কক্ষ Hall, আসন 9।'], $this->bell($s['mine']->user, 'seat_plan'));
        $this->assertSame([2, 1, 0], $this->tally([$s['parent'], $s['other']->user, $s['karimUser']], 'seat_plan'), 'two children, two seats');
        $this->travel(15)->minutes();
        $this->api('PUT', $s['host'], "exams/{$id}/seat-plan/{$s['mine']->id}", $s['admin'], ['room_name' => 'Hall', 'seat_number' => '8'])->assertOk();
        $this->work();
        $this->assertSame([3, 2, 1], $this->tally([$s['parent'], $s['mine']->user, $s['other']->user], 'seat_plan'));
    }

    public function test_papers_and_promotion(): void
    {
        $s = $this->s;
        $this->api('POST', $s['host'], "students/{$s['mine']->id}/certificates", $s['admin'], ['type' => 'merit', 'title' => 'Merit'])->assertCreated();
        $this->in(function () use ($s) {
            app(TcService::class)->issue(Student::find($s['other']->id), ['reason' => 'moved away'], $s['admin']->id);
            $up = Program::create(['name' => 'Class 11']);
            app(PromotionService::class)->promote([$s['sister']->id], Batch::create(['program_id' => $up->id, 'name' => 'X'])->id);
            $year = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'status' => 'planned']);
            $r = app(YearStudentService::class)->promote($year, $up->id, null, [$s['mine']->id], $s['admin']->id);
            $this->assertSame(1, $r['promoted']);
        });
        $this->work();
        $this->assertCount(1, $this->bell($s['mine']->user, 'certificate_issued'));
        $tc = $this->bell($s['other']->user, 'certificate_issued');
        $this->assertStringContainsString('ছাড়পত্র', $tc[0]);
        $this->assertStringNotContainsString('moved', $tc[0]);
        $this->assertSame(['উত্তীর্ণ | অভিনন্দন! Sister Class 11 — X-এ উত্তীর্ণ হয়েছে।'], $this->bell($s['sister']->user, 'promotion'));
        $this->assertSame(['উত্তীর্ণ | অভিনন্দন! Mine Class 11-এ উত্তীর্ণ হয়েছে।'], $this->bell($s['mine']->user, 'promotion'));
        $this->assertSame([2, 0], $this->tally([$s['parent'], $s['karimUser']], 'promotion'));
    }

    public function test_the_mess_bill_goes_to_the_parents(): void
    {
        $s = $this->s;
        $this->in(function () use ($s) {
            $h = Hostel::create(['name' => 'Hall', 'type' => 'boys', 'total_rooms' => 1]);
            $m = HostelMessMonth::create(['hostel_id' => $h->id, 'month' => '2026-10', 'mode' => 'fixed_monthly', 'total_meals' => '1', 'total_bazar' => '0', 'closed_at' => now()]);
            foreach ([[$s['mine'], '2500.00'], [$s['other'], '0.00']] as [$st, $amount]) HostelMessBill::create(['mess_month_id' => $m->id, 'student_id' => $st->id, 'kind' => 'bill', 'meals' => '1', 'amount' => $amount]);
            app(StudentAnnouncer::class)->messBills($m);
        });
        $this->work();
        $this->assertSame(['হোস্টেলের খাবারের বিল | Mine-এর 2026-10 মাসের খাবারের বিল 2500.00 টাকা।'], $this->bell($s['parent'], 'hostel_bill'));
        $this->assertSame([0, 0], $this->tally([$s['mine']->user, $s['other']->parents()->first()], 'hostel_bill'));
    }

    public function test_the_evening_before(): void
    {
        $s = $this->s;
        $id = $this->exam($s);
        $row = fn ($sub, $d) => ['subject_id' => $sub->id, 'full_marks' => 100, 'pass_marks' => 33, 'exam_date' => $d, 'start_time' => '10:00', 'end_time' => '13:00'];
        $this->api('PUT', $s['host'], "exams/{$id}/subjects", $s['admin'], ['subjects' => [$row($s['bangla'], '2026-11-16'), $row($s['physics'], '2026-11-18')]])->assertOk();
        $this->in(function () use ($s) {
            InstitutionEvent::forceCreate(['institution_id' => $s['i']->id, 'title' => 'Fair', 'type' => 'other', 'event_date' => '2026-11-16', 'target_audience' => 'teachers', 'created_by' => $s['admin']->id, 'created_at' => '2026-11-10 10:00:00']);
            InstitutionEvent::forceCreate(['institution_id' => $s['i']->id, 'title' => 'Entered today', 'type' => 'other', 'event_date' => '2026-11-16', 'target_audience' => 'teachers', 'created_by' => $s['admin']->id, 'created_at' => '2026-11-15 09:00:00']);
            $b = Book::create(['title' => 'Poems', 'total_copies' => 5, 'available_copies' => 3]);
            foreach (['2026-11-16', '2026-11-17'] as $due) BookIssue::create(['book_id' => $b->id, 'student_id' => $s['mine']->id, 'issued_by' => $s['admin']->id, 'issue_date' => '2026-11-10', 'due_date' => $due, 'status' => 'issued']);
            $n = Notice::create(['title' => 'Rules', 'content' => 'x', 'target' => 'all', 'published_at' => now()->subDay(), 'created_by' => $s['admin']->id, 'require_ack' => true, 'ack_deadline' => '2026-11-16']);
            NoticeReceipt::create(['notice_id' => $n->id, 'user_id' => $s['parent']->id, 'read_at' => now(), 'acknowledged_at' => now()]);
            NoticeReceipt::create(['notice_id' => $n->id, 'user_id' => $s['karimUser']->id, 'read_at' => now()]);
        });
        $this->artisan('reminders:tomorrow')->assertSuccessful();
        $this->artisan('reminders:tomorrow')->assertSuccessful();
        $this->work();
        $this->assertSame(['আগামীকাল পরীক্ষা | আগামীকাল "Half yearly" পরীক্ষার বাংলা। সময়: 10:00।'], $this->bell($s['parent'], 'exam_tomorrow'));
        $this->assertSame(['আগামীকাল অনুষ্ঠান | আগামীকাল "Fair" অনুষ্ঠান।'], $this->bell($s['karimUser'], 'event_tomorrow'));
        $this->assertSame(['বই ফেরতের শেষ দিন | Mine-এর নেওয়া "Poems" বইটি ফেরত দেওয়ার শেষ দিন আগামীকাল।'], $this->bell($s['mine']->user, 'book_due'));
        $this->assertSame([0, 1, 1], $this->tally([$s['parent'], $s['karimUser'], $s['mine']->user], 'notice_reminder'), 'who confirmed is left alone, who only read is not');
    }

    public function test_access_to_pages_and_attendance_and_a_cancelled_training(): void
    {
        $s = $this->s;
        $clerk = $this->person('institution_staff', 'clerk');
        $grant = fn (array $pages) => $this->api('PUT', $s['host'], "admin/users/{$clerk->id}/page-grants", $s['admin'], ['pages' => $pages])->assertOk();
        $grant([]);
        $this->work();
        $this->assertSame([], $this->bell($clerk, 'access_changed'), 'nothing changed');
        $grant(['students']);
        $grant(['students', 'subjects']);
        $g = $this->api('POST', $s['host'], "batches/{$s['a']->id}/attendance-grants", $s['admin'], ['user_id' => $clerk->id])->assertCreated()->json('data.id');
        $this->api('DELETE', $s['host'], "attendance-grants/{$g}", $s['admin'])->assertOk();
        $t = $this->in(fn () => TeacherTraining::create(['teacher_id' => Teacher::where('employee_id', 'T-K')->first()->id, 'title' => 'ICT', 'status' => 'planned'])->id);
        $this->api('PATCH', $s['host'], "teacher-trainings/{$t}/cancel", $s['admin'])->assertOk();
        $this->work();
        $rows = $this->bell($clerk, 'access_changed');
        $this->assertCount(3, $rows, 'the pages once, the attendance given and taken');
        $this->assertStringContainsString('Class 10 — A-এর হাজিরা নেওয়ার অনুমতি তুলে নেওয়া হয়েছে', implode(' ', $rows));
        $this->assertSame([[1, 0], [0, 0]], [$this->tally([$s['karimUser'], $s['otherUser']], 'cpd_cancelled'), $this->tally([$s['admin'], $s['karimUser']], 'access_changed')]);
    }

    public function test_requests_reach_those_who_decide(): void
    {
        $s = $this->s;
        $holder = $this->person('institution_staff', 'holder');
        $accountant = $this->person('accountant', 'accountant');
        $this->in(function () use ($s, $holder) {
            foreach (['scholarships' => 'edit', 'refunds' => 'view'] as $page => $access) AdminPageGrant::create(['user_id' => $holder->id, 'page_key' => $page, 'access' => $access, 'granted_by' => $s['admin']->id]);
        });
        $sch = $this->api('POST', $s['host'], 'scholarships', $s['admin'], ['name' => 'Grant', 'amount' => '100'])->assertCreated()->json('data.id');
        $this->api('POST', $s['host'], "scholarships/{$sch}/apply", $s['parent'], ['student_id' => $s['mine']->id, 'reason' => 'father is ill'])->assertCreated();
        $this->api('POST', $s['host'], 'parent/testimonials', $s['parent'], ['student_id' => $s['mine']->id, 'comment' => 'A very good school indeed'])->assertCreated();
        $this->api('POST', $s['host'], 'teacher/trainings', $s['karimUser'], ['title' => 'Course', 'completed_date' => '2026-11-10', 'duration_hours' => 4])->assertCreated();
        $this->in(function () use ($s, $accountant) {
            $cat = FeeCategory::create(['name' => 'Tuition', 'amount' => '500.00', 'frequency' => 'monthly']);
            $line = FeePayment::create(['student_id' => $s['mine']->id, 'fee_category_id' => $cat->id, 'amount' => '500.00', 'paid_amount' => '500.00', 'payment_method' => 'cash', 'receipt_no' => 'R-1', 'line_no' => 1, 'paid_at' => now(), 'collected_by' => $s['admin']->id, 'status' => 'paid']);
            app(FeeRefundService::class)->create(['request_key' => (string) Str::uuid(), 'student_id' => $s['mine']->id, 'original_receipt_no' => 'R-1', 'refund_lines' => [['fee_payment_id' => $line->id, 'amount' => '40.00']], 'reason' => 'Correction', 'method' => 'cash'], $accountant->id);
        });
        $this->work();
        $this->assertSame([4, 1, 0, 0, 0], $this->tally([$s['admin'], $holder, $accountant, $s['parent'], $s['karimUser']], 'request_waiting'));
        $all = implode(' ', $this->bell($s['admin'], 'request_waiting'));
        foreach (['ফি ফেরতের', 'বৃত্তির', 'মন্তব্য', 'প্রশিক্ষণ'] as $w) $this->assertStringContainsString($w, $all);
        foreach (['ill', 'Correction', '40.00', 'very good'] as $w) $this->assertStringNotContainsString($w, $all);
        $this->assertStringContainsString('বৃত্তির', $this->bell($holder, 'request_waiting')[0]);
    }

    public function test_admins_hear_of_stock_a_payment_the_domain_and_a_new_admin(): void
    {
        $s = $this->s;
        $second = $this->person('admin', 'second');
        $this->in(function () use ($s) {
            $item = InventoryItem::create(['code' => 'P', 'name' => 'Pen', 'unit' => 'pcs', 'sale_price' => '5.00', 'reorder_level' => '10.00', 'is_sellable' => true]);
            $move = fn (string $type, string $qty) => app(InventoryService::class)->move($type, ['item_id' => $item->id, 'qty' => $qty, 'unit_amount' => '3.00', 'note' => 'n', 'issued_to_type' => 'other'], $s['admin']);
            $move('receive', '12');
            $move('damage', '1');                                            // 11: above the level
            $move('damage', '1');                                            // 10: reached
            $move('damage', '1');                                            // 9: known already
            app(OfficeAnnouncer::class)->paymentToReview((new OnlinePayment)->forceFill(['id' => 7]));
        });
        $d = $this->in(fn () => InstitutionDomain::forceCreate(['institution_id' => $s['i']->id, 'domain' => 'school.example.test', 'status' => 'active']));
        app(OfficeAnnouncer::class)->domain($d, 'active');                       // the check has no bound institution
        $new = $this->api('POST', $s['host'], 'admin/handover/new-admin', $s['admin'], ['name' => 'New Head', 'phone' => '01911000777'])->assertCreated();
        $this->work();
        foreach (['stock_low', 'payment_review', 'domain_state', 'admin_new'] as $type) $this->assertSame([1, 1, 0, 0], $this->tally([$s['admin'], $second, $s['karimUser'], $s['parent']], $type), $type);
        $this->assertCount(0, $this->bell(User::where('phone', '01911000777')->first(), 'admin_new'));
        $row = $this->bell($second, 'admin_new')[0];
        $this->assertStringNotContainsString((string) $new->json('data.temporary_password'), $row);
        $this->assertStringNotContainsString('01911000777', $row);
    }

    public function test_an_import_tells_its_starter_how_it_ended(): void
    {
        $s = $this->s;
        [$ok, $bad] = $this->in(fn () => [ImportJob::forceCreate(['institution_id' => $s['i']->id, 'kind' => 'students', 'status' => 'done', 'summary' => ['ok' => 3], 'file_path' => 'x', 'created_by' => $s['admin']->id]),
            ImportJob::forceCreate(['institution_id' => $s['i']->id, 'kind' => 'students', 'status' => 'running', 'file_path' => 'x', 'created_by' => $s['admin']->id])]);
        $this->in(fn () => app(OfficeAnnouncer::class)->importEnded($ok));
        $this->mock(ImportService::class)->shouldReceive('run')->andThrow(new \RuntimeException('secret detail'));
        try {
            $this->in(fn () => (new RunImportJob($bad->id, $s['i']->id))->handle(app(ImportService::class)));
            $this->fail('the error goes on');
        } catch (\RuntimeException) {
        }
        $this->work();
        $rows = implode(' ', $this->bell($s['admin'], 'import_finished'));
        $this->assertStringContainsString('3টি সারি যোগ হয়েছে', $rows);
        $this->assertStringContainsString('শেষ করা যায়নি', $rows);
        $this->assertStringNotContainsString('secret', $rows);
        $this->assertSame([0], $this->tally([$s['karimUser']], 'import_finished'));
    }

    public function test_the_owner_of_an_account_hears_of_a_lock_and_a_new_password_but_not_of_the_first_one(): void
    {
        $s = $this->s;
        $u = $s['karimUser'];
        $wrong = fn () => $this->in(function () use ($u) { for ($i = 0; $i < config('auth_policy.lockout.attempts'); $i++) app(LoginService::class)->attempt($u->fresh(), 'nope'); });
        $wrong();
        $u->forceFill(['locked_until' => null])->save();
        $wrong();                                                            // again the same day
        $u->forceFill(['locked_until' => null, 'password' => 'Secret@1234', 'must_change_password' => true])->save();
        $change = fn (string $from, string $to) => $this->api('PATCH', $s['host'], 'auth/change-password', $u->fresh(), ['current_password' => $from, 'password' => $to, 'password_confirmation' => $to])->assertOk();
        $change('Secret@1234', 'Another@1234');
        $this->work();
        $this->assertCount(1, $this->bell($u, 'account_security'), 'one lock a day, nothing about the first password');
        $change('Another@1234', 'Third@12345');
        $this->work();
        $rows = implode(' ', $this->bell($u, 'account_security'));
        $this->assertStringContainsString('বারবার ভুল পাসওয়ার্ড', $rows);
        $this->assertStringContainsString('পাসওয়ার্ড বদলেছে', $rows);
        $this->assertStringNotContainsString('Third', $rows);
        $this->assertSame([2, 0, 0], $this->tally([$u, $s['admin'], $s['otherUser']], 'account_security'));
        // somebody of the platform has no bell of an institution
        $super = User::create(['institution_id' => null, 'name' => 's', 'phone' => '01700000099', 'role' => 'super_admin', 'password' => 'Super-pass-2026', 'is_active' => true]);
        $n = Queue::pushed(SendBellJob::class)->count();
        app(OfficeAnnouncer::class)->account($super, 'password');
        $this->assertSame($n, Queue::pushed(SendBellJob::class)->count());
    }

    public function test_every_new_type_has_its_switch(): void
    {
        foreach (['result_corrected', 'online_exam_graded', 'online_exam_retimed', 'online_exam_restored', 'seat_plan', 'certificate_issued', 'promotion', 'hostel_bill', 'exam_tomorrow', 'event_tomorrow', 'book_due', 'notice_reminder',
            'access_changed', 'cpd_cancelled', 'request_waiting', 'payment_review', 'stock_low', 'domain_state', 'admin_new', 'import_finished', 'account_security'] as $type) $this->assertContains(Push::eventOf($type), Push::EVENTS, $type);
    }
}
