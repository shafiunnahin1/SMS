<?php

namespace Tests\Feature\Fees;

use App\Jobs\{AutoFeeReminderJob, RunSmsCampaignJob, SendCampaignSmsJob, SendDueBellsJob};
use App\Models\{AuditLog, FeeCategory, FeeReminderStudent, Institution, PlatformSetting, SmsCampaign, User};
use App\Services\Sms\{SmsCampaigns, SmsGateway};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Cache, Queue};
use Tests\Feature\Exams\ExamFixture;
use Tests\Feature\Sms\FakeGateway;
use Tests\TestCase;

// D377 (3), (5), (6) DUE.2: the reminders that go by themselves. Off until switched on; one run for each day chosen; the bell first, the SMS by its own switch.
// The fixture: Mine and Sister have one guardian (…001), Other another one (…002). Each owes 150.50.
class AutoFeeReminderTest extends TestCase
{
    use RefreshDatabase, ExamFixture, \Tests\Feature\Access\PanelRequests;

    private const ON = ['on' => true, 'days' => [12, 5], 'hour' => 9, 'who' => 'all', 'sms' => true, 'sms_days' => 3];

    private function open(string $slug, string $balance = '100.00'): array
    {
        $this->at('2030-03-10 10:00');
        $s = $this->school($slug);
        $s['i']->forceFill(['sms_universal_enabled' => true, 'sms_own_enabled' => false, 'sms_balance' => $balance, 'settings' => ['sms_short_name' => 'Rt'] + ($s['i']->settings ?? [])])->save();
        $s['i'] = $s['i']->fresh();
        PlatformSetting::write('sms_rate', '0.40');
        Tenancy::as($s['i'], fn () => FeeCategory::create(['name' => 'Session', 'amount' => '150.50', 'frequency' => 'once', 'applicable_to' => 'all']));
        $s['ids'] = [$s['mine']->id, $s['sister']->id, $s['other']->id];
        $s['parent2'] = User::where('institution_id', $s['i']->id)->where('phone', '01711000002')->first();
        $this->app->instance(SmsGateway::class, $s['g'] = new FakeGateway([]));
        $this->app->forgetInstance(\App\Services\SmsService::class);
        return $s;
    }

    private function at(string $time): void { Carbon::setTestNow(Carbon::parse($time, 'Asia/Dhaka')->setTimezone(config('app.timezone'))); }

    private function set(array $s, array $d = []) { return $this->api('PUT', $s['host'], 'fees/reminders/settings', $s['admin'], $d + self::ON); }

    private function choose(array $s, array $ids, ?string $choice) { return $this->api('PUT', $s['host'], 'fees/reminders/choice', $s['admin'], ['ids' => $ids, 'choice' => $choice]); }

    /** the scheduler at this time, then everything it queued */
    private function tick_(array $s, string $time): void
    {
        $this->at($time);
        $this->artisan('fees:remind')->assertSuccessful();
        Tenancy::as($s['i']->fresh(), fn () => app(SmsCampaigns::class)->sweep());
        foreach ([AutoFeeReminderJob::class, SendDueBellsJob::class, RunSmsCampaignJob::class, SendCampaignSmsJob::class] as $job) {
            foreach (Queue::pushed($job) as $j) Tenancy::as(Institution::find($j->institutionId), fn () => $this->app->call([$j, 'handle']));
        }
        Queue::fake();
    }

    private function runs(array $s): int { return Tenancy::as($s['i'], fn () => SmsCampaign::where('kind', 'reminder')->count()); }

    private function bells(User $u, string $type = 'fee_due_reminder') { return $u->fresh()->notifications()->get()->where('data.type', $type); }

    public function test_off_until_switched_on_then_once_on_each_day_at_the_hour(): void
    {
        $s = $this->open('auto-a');
        $this->api('GET', $s['host'], 'fees/reminders/settings', $s['admin'])->assertOk()->assertExactJson(['success' => true, 'data' => ['settings' => ['on' => false, 'days' => [10], 'hour' => 10, 'who' => 'all', 'sms' => false, 'sms_days' => 2], 'next_at' => null, 'chosen' => []]]);
        $this->tick_($s, '2030-03-10 10:05');
        $this->assertSame(0, $this->runs($s), 'off');

        $r = $this->set($s)->assertOk()->assertJsonPath('data.settings.days', [5, 12])->json('data.next_at');
        $this->assertSame('2030-03-12 09:00', Carbon::parse($r)->setTimezone('Asia/Dhaka')->format('Y-m-d H:i'));
        $this->assertSame('Rt', $s['i']->fresh()->settings['sms_short_name'], 'the other settings stay');
        foreach (['2030-03-11 09:00', '2030-03-12 08:55'] as $t) $this->tick_($s, $t);
        $this->assertSame(0, $this->runs($s));
        foreach (['09:00', '09:05', '10:55'] as $t) $this->tick_($s, "2030-03-12 {$t}");
        $this->assertSame(1, $this->runs($s));
        Cache::flush();
        $this->tick_($s, '2030-03-12 10:55');
        $this->assertSame(1, $this->runs($s), 'an emptied cache makes no second one');
        $this->assertSame([1, 1], [$this->bells($s['parent'])->count(), $this->bells($s['parent2'])->count()]);
        $c = Tenancy::as($s['i'], fn () => SmsCampaign::sole());
        $this->assertSame([null, 'scheduled', '2030-03-15 09:00'], [$c->created_by, $c->status, $c->scheduled_at->setTimezone('Asia/Dhaka')->format('Y-m-d H:i')]);
        $this->api('GET', $s['host'], 'fees/reminders', $s['admin'])->assertJsonPath('data.reminders.0.auto', true)->assertJsonPath('data.options.days', 3);

        $this->bells($s['parent'])->first()->markAsRead();
        $this->tick_($s, '2030-03-15 08:59');
        $this->assertSame([], $s['g']->sent);
        $this->tick_($s, '2030-03-15 09:00');
        $this->assertSame(['01711000002'], array_column($s['g']->sent, 'phone'), 'only who has not seen it');
        $this->tick_($s, '2030-04-05 09:00');
        $this->assertSame(2, $this->runs($s));
        Tenancy::as($s['i'], function () use ($s) {
            $this->assertEquals(['students' => 3, 'sms' => 'unseen', 'auto' => true], AuditLog::where('action', 'fee_reminder.sent')->first()->new_data, 'no name, phone or amount');
            $this->assertSame(1, AuditLog::where('action', 'fee_reminder.settings')->count());
        });
    }

    public function test_a_late_scheduler_a_passed_hour_and_a_closed_module(): void
    {
        $s = $this->open('auto-b');
        $this->at('2030-03-12 09:30');
        $this->set($s);
        $this->tick_($s, '2030-03-12 09:35');
        $this->assertSame(0, $this->runs($s), 'switched on after the hour: not made up for');
        $this->tick_($s, '2030-04-05 11:00');
        $this->assertSame(0, $this->runs($s), 'two hours late is too late');
        $this->tick_($s, '2030-04-12 10:30');
        $this->assertSame(1, $this->runs($s), 'a little late is all right');
        $s['i']->fresh()->forceFill(['enabled_modules' => ['fees' => false]])->save();
        Cache::flush();
        $this->tick_($s, '2030-05-05 09:00');
        $this->assertSame(1, $this->runs($s));
    }

    public function test_the_chosen_the_left_out_and_what_it_would_cost_today(): void
    {
        $s = $this->open('auto-c');
        $next = fn () => array_values(array_intersect_key($this->api('GET', $s['host'], 'fees/reminders/next', $s['admin'])->assertOk()->json('data'), ['students' => 1, 'recipients' => 1, 'cost' => 1]));
        $this->set($s, ['sms' => false]);
        $this->assertSame([3, 2, '0.80'], $next());
        $this->choose($s, [$s['other']->id], 'exclude')->assertOk()->assertJsonPath('data.chosen', [['id' => $s['other']->id, 'name' => 'Other', 'choice' => 'exclude']]);
        $this->assertSame([2, 1, '0.40'], $next());
        $this->set($s, ['who' => 'ticked', 'sms' => false]);
        $this->assertSame([0, 0, '0.00'], $next(), 'nobody is chosen yet');
        $this->tick_($s, '2030-03-12 09:00');
        $this->assertSame(0, $this->runs($s), 'nobody: no run');
        $this->choose($s, [$s['other']->id, $s['sister']->id], 'include')->assertOk();
        $this->assertSame(2, Tenancy::as($s['i'], fn () => FeeReminderStudent::count()), 'one row for a student');
        $this->tick_($s, '2030-04-05 09:00');
        $c = Tenancy::as($s['i'], fn () => SmsCampaign::sole());
        $this->assertEqualsCanonicalizing([$s['other']->id, $s['sister']->id], $c->audience['ids']);
        $this->assertSame(['none', 'done'], [$c->audience['sms'], $c->status], 'SMS has its own switch');
        $this->assertStringContainsString('150.50', $this->bells($s['parent'])->first()->data['body']);
        $this->choose($s, [$s['other']->id, $s['sister']->id], null)->assertJsonPath('data.chosen', []);
    }

    public function test_three_days_rest_and_a_short_wallet(): void
    {
        $s = $this->open('auto-d');
        $this->set($s, ['days' => [12], 'sms_days' => 1]);
        $this->tick_($s, '2030-03-12 09:00');
        $this->api('POST', $s['host'], 'fees/reminders', $s['admin'], ['ids' => [$s['other']->id], 'sms' => 'now'])->assertCreated();
        $this->tick_($s, '2030-03-12 09:10');
        $this->assertSame(['01711000002'], array_column($s['g']->sent, 'phone'));
        $s['g']->sent = [];
        \Illuminate\Support\Facades\DB::table('sms_logs')->update(['sent_at' => now()]);      // the database's own clock is not the test's
        $this->tick_($s, '2030-03-13 09:00');
        $this->assertSame(['01711000001'], array_column($s['g']->sent, 'phone'), 'who had one yesterday gets no second one');

        $s['g']->sent = [];
        $s['i']->fresh()->forceFill(['sms_balance' => '0.40'])->save();
        $this->tick_($s, '2030-04-12 09:00');
        $this->tick_($s, '2030-04-13 09:00');
        $this->assertSame([], $s['g']->sent, 'the wallet cannot pay for all: none');
        $this->assertCount(1, $this->bells($s['admin'], 'sms_low'));
        $this->assertCount(0, $this->bells($s['parent'], 'sms_low'));
    }

    public function test_only_the_admin_changes_it_and_never_of_another_institution(): void
    {
        $s = $this->open('auto-e');
        foreach ([['days' => []], ['days' => [1, 2, 3]], ['days' => [29]], ['days' => [4, 4]], ['hour' => 6], ['hour' => 22], ['who' => 'x'], ['sms_days' => 8], ['sms_days' => 0]] as $bad) $this->set($s, $bad)->assertStatus(422);
        $t = $s['karimUser'];
        $this->tick($t, ['fee-reminders' => 'edit']);
        $this->panel('GET', $s['host'], 'fees/reminders/settings', $t)->assertOk();
        $this->panel('GET', $s['host'], 'fees/reminders/next', $t)->assertOk();
        $this->panel('PUT', $s['host'], 'fees/reminders/settings', $t, self::ON)->assertForbidden();
        $this->panel('PUT', $s['host'], 'fees/reminders/choice', $t, ['ids' => $s['ids'], 'choice' => 'include'])->assertForbidden();
        $foreign = $this->school('auto-f');
        $this->choose($s, [$s['mine']->id, $foreign['mine']->id], 'include')->assertNotFound();
        $this->assertSame(0, FeeReminderStudent::anyInstitution()->count());
    }
}
