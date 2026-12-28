<?php

namespace Tests\Feature\Notifications;

use App\Jobs\{AnnounceAttendanceJob, NotifyAbsentParentsJob, SendBellJob, SendSmsJob};
use App\Models\{AuditLog, Institution, User, Voucher};
use App\Services\{CashBookService, ExpenseService};
use App\Services\Notifications\LedgerAnnouncer;
use App\Services\Push\Push;
use App\Support\{NoticeCatalog, Tenancy};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D365 PUSH.3 (part 4): present and late, the hifz of the day, the cash book, vouchers, the daily count and changed settings. The right
// people of the same institution, once, without an SMS; no amount, reason, value or secret.
class LedgerBellEventsTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    private array $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-15 10:00:00');   // a Sunday
        $this->s = $this->school('bell-last');
        $this->s['i']->forceFill(['enabled_modules' => null, 'settings' => ['sms_events' => ['attendance_absent' => 'off']]])->save();
    }

    /** run the queued bell jobs, all of them each time: a repeat must add nothing */
    private function work(): void
    {
        $this->app['auth']->forgetGuards();
        foreach ([NotifyAbsentParentsJob::class, AnnounceAttendanceJob::class, SendBellJob::class] as $class) {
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

    private function sheet(string $date, string $status): void
    {
        $s = $this->s;
        $this->api('POST', $s['host'], 'attendance', $s['admin'], ['batch_id' => $s['a']->id, 'date' => $date, 'records' => [['student_id' => $s['mine']->id, 'status' => $status]]])->assertSuccessful();
        $this->work();
        $this->travel(1)->minutes();
    }

    public function test_the_parents_hear_each_change_of_the_status_and_nothing_twice(): void
    {
        $s = $this->s;
        $n = fn () => array_map(fn ($t) => count($this->bell($s['parent'], "attendance_{$t}")), ['present', 'late', 'absent']);
        $this->sheet('2026-11-15', 'present');
        $this->sheet('2026-11-15', 'present');
        $this->assertSame([1, 0, 0], $n());
        $this->assertStringContainsString('Mine 15/11/2026 তারিখে উপস্থিত', $this->bell($s['parent'], 'attendance_present')[0]);
        $this->sheet('2026-11-15', 'absent');
        $this->sheet('2026-11-15', 'absent');
        $this->assertSame([1, 0, 1], $n());
        $this->sheet('2026-11-15', 'late');
        $this->assertSame([1, 1, 1], $n());
        $this->sheet('2026-11-15', 'absent');
        $this->sheet('2026-11-15', 'present');
        $this->assertSame([2, 1, 2], $n(), 'the last message is always what the sheet says');
        $this->sheet('2026-11-12', 'present');
        $this->assertSame([2, 1, 2], $n(), 'an earlier day filled in late is no news');
        $this->sheet('2026-11-12', 'late');
        $this->assertSame([2, 2, 2], $n(), 'its correction is');
        $this->assertSame([0, 0], $this->tally([$s['mine']->user, $s['karimUser']], 'attendance_present'));
    }

    public function test_a_status_corrected_before_the_job_runs_is_not_told(): void
    {
        $s = $this->s;
        foreach (['present', 'absent'] as $status) $this->api('POST', $s['host'], 'attendance', $s['admin'], ['batch_id' => $s['a']->id, 'date' => '2026-11-15', 'records' => [['student_id' => $s['mine']->id, 'status' => $status]]])->assertSuccessful();
        $this->work();
        $this->assertSame([[0], [1]], [$this->tally([$s['parent']], 'attendance_present'), $this->tally([$s['parent']], 'attendance_absent')]);
    }

    public function test_the_hifz_of_today_once_a_day_to_the_parents(): void
    {
        $s = $this->s;
        $this->api('PUT', $s['host'], 'admin/settings/hifz', $s['admin'], ['enabled' => true, 'pages_per_para' => 20, 'stale_days' => 7, 'show_parents' => true])->assertOk();
        $write = fn (string $k, string $d) => $this->api('POST', $s['host'], 'hifz/records', $s['admin'], ['student_id' => $s[$k]->id, 'record_date' => $d, 'kind' => 'sabaq', 'from_surah' => 1, 'from_ayah' => 1, 'to_surah' => 1, 'to_ayah' => 5, 'quality' => 4])->assertCreated()->json('data.id');
        $write('other', '2026-11-14');                                        // not of today
        $id = $write('mine', '2026-11-15');
        $write('mine', '2026-11-15');
        $this->api('PUT', $s['host'], "hifz/records/{$id}", $s['admin'], ['record_date' => '2026-11-15', 'kind' => 'sabaq', 'from_surah' => 1, 'from_ayah' => 1, 'to_surah' => 1, 'to_ayah' => 7, 'quality' => 4])->assertOk();
        $this->s['i']->refresh();
        $this->work();
        $this->assertSame(['হিফজের পড়া | Mine-এর আজকের হিফজের পড়া লেখা হয়েছে।'], $this->bell($s['parent'], 'hifz_entry'));
        $this->assertSame([0, 0], $this->tally([$s['mine']->user, $s['other']->parents()->first()], 'hifz_entry'));
    }

    public function test_the_cash_book_vouchers_and_the_daily_count(): void
    {
        $s = $this->s;
        $accountant = $this->person('accountant', 'accountant');
        $row = ['type' => 'journal', 'date' => '2026-11-15', 'narration' => 'n', 'status' => 'posted'];
        $this->in(function () use ($s, $row) {
            app(ExpenseService::class)->create(['category' => 'office', 'title' => 'Secret lamp', 'amount' => '77.00', 'expense_date' => '2026-11-15'], $s['admin']->id);
            Voucher::create($row + ['voucher_no' => 'JV-1', 'source' => 'manual', 'created_by' => $s['admin']->id]);
            Voucher::create($row + ['voucher_no' => 'JV-2', 'source' => 'fee']);   // posted by the system
            app(LedgerAnnouncer::class)->voucherReversed(Voucher::where('voucher_no', 'JV-1')->first());
            app(CashBookService::class)->close('2026-11-15', ['opening_cash' => '100.00', 'counted_cash' => '23.00'], $s['admin']->id);
            app(CashBookService::class)->reopen('2026-11-15', 'a private reason', $s['admin']->id);
        });
        $this->travelTo('2026-11-15 20:00:00');
        $this->artisan('finance:daily-count')->assertSuccessful();
        $this->artisan('finance:daily-count')->assertSuccessful();
        $this->travelTo('2026-11-16 20:00:00');
        $this->artisan('finance:daily-count')->assertSuccessful();           // nothing new
        $this->work();
        foreach (['cashbook_closed', 'cashbook_reopened', 'voucher_reversed', 'finance_daily'] as $type) {
            $this->assertSame([1, 1, 0, 0], $this->tally([$s['admin'], $accountant, $s['karimUser'], $s['parent']], $type), $type);
            foreach (['77', '23.00', 'lamp', 'private'] as $w) $this->assertStringNotContainsString($w, $this->bell($accountant, $type)[0]);
        }
        $this->assertSame(['দিনের খরচ ও ভাউচার | গত এক দিনে নতুন লেখা হয়েছে: খরচ 1টি, ভাউচার 1টি।'], $this->bell($accountant, 'finance_daily'));
    }

    public function test_a_changed_setting_names_the_person_and_the_page_once_in_ten_minutes(): void
    {
        $s = $this->s;
        $second = $this->person('admin', 'second');
        $second->forceFill(['locale' => 'en'])->save();
        $elsewhere = $this->makeUser($this->makeInstitution('bell-far', 'school'), 'admin');
        $log = fn (string $action) => $this->in(fn () => AuditLog::record($action, $s['i'], ['secret_key' => 'sk-123']));
        $log('payment_gateway.saved');
        $log('payment_gateway.disabled');                                     // the same page
        $log('library.settings');
        $log('library.book_added');                                           // no setting
        $this->work();
        $this->assertSame([2, 2, 0, 0], $this->tally([$s['admin'], $second, $s['karimUser'], $elsewhere], 'settings_changed'));
        $all = implode(' ', $this->bell($s['admin'], 'settings_changed'));
        $this->assertStringContainsString($s['admin']->name . ' "অনলাইন পেমেন্ট" সেটিংস বদলেছেন', $all);
        $this->assertStringNotContainsString('sk-123', $all);
        $this->assertStringContainsString('changed the settings "Online payment"', implode(' ', $this->bell($second, 'settings_changed')));
        $this->travel(11)->minutes();
        $log('payment_gateway.saved');
        // the platform changes something: no institution is bound and the person is not named
        $super = User::create(['institution_id' => null, 'name' => 'Root Person', 'phone' => '01700000099', 'role' => 'super_admin', 'password' => 'Super-pass-2026', 'is_active' => true]);
        $this->actingAs($super);
        AuditLog::record('institution.updated', $s['i']);
        AuditLog::record('sms_sender.updated', $super);                       // no institution
        $this->work();
        $rows = implode(' ', $this->bell($s['admin'], 'settings_changed'));
        $this->assertSame([4], $this->tally([$s['admin']], 'settings_changed'));
        $this->assertStringContainsString('প্ল্যাটফর্ম কর্তৃপক্ষ "প্রতিষ্ঠানের তথ্য"', $rows);
        $this->assertStringNotContainsString('Root', $rows);
    }

    public function test_every_setting_of_the_catalogue_has_a_page_with_a_name_and_every_type_a_switch(): void
    {
        $settings = array_keys(array_filter(NoticeCatalog::TOLD, fn ($x) => str_starts_with($x[1], 'every admin: who changed')));
        $this->assertEqualsCanonicalizing($settings, array_keys(LedgerAnnouncer::SETTING_PAGES));
        foreach (['bn', 'en'] as $l) $this->assertEqualsCanonicalizing(array_unique(array_values(LedgerAnnouncer::SETTING_PAGES)), array_keys(__('bell.setting_pages', [], $l)));
        foreach (['attendance_present', 'attendance_late', 'hifz_entry', 'cashbook_closed', 'cashbook_reopened', 'voucher_reversed', 'finance_daily', 'settings_changed'] as $t) $this->assertContains(Push::eventOf($t), Push::EVENTS, $t);
    }
}
