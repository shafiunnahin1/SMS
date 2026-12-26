<?php

namespace Tests\Feature\Sms;

use App\Jobs\{RunSmsCampaignJob, SendCampaignSmsJob};
use App\Models\{AuditLog, Consent, FeeCategory, PlatformSetting, SmsCampaign, SmsCreditTransaction, SmsLog, SmsTemplate, StaffMember};
use App\Services\Sms\{SmsCampaigns, SmsGateway};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D374 (5) CPL.2, communication-plus.md sections 2 and 7 (CampaignEstimateTest, QuietHoursTest, ScheduleDispatchTest, RetryTest, ConsentFilterTest,
// CommunicationTenancyTest): one phone one SMS, the cost before anything goes, a typed count from 500 on, nothing from 22:00 to 07:00 nor to a phone
// that switched SMS off, three more tries, and a report.
class SmsCampaignTest extends TestCase
{
    use RefreshDatabase, ExamFixture, \Tests\Feature\Access\PanelRequests;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2030-03-10 10:00', 'Asia/Dhaka')->setTimezone(config('app.timezone')));
    }

    private function open(string $slug, array $attrs = []): array
    {
        $s = $this->school($slug);
        $s['i']->forceFill($attrs + ['sms_universal_enabled' => true, 'sms_own_enabled' => false, 'sms_balance' => '100.00', 'settings' => ['sms_short_name' => 'Rt'] + ($s['i']->settings ?? [])])->save();
        $s['i'] = $s['i']->fresh();
        PlatformSetting::write('sms_rate', '0.40');
        return $s;
    }

    private function gateway(array $refuse = []): FakeGateway
    {
        $this->app->instance(SmsGateway::class, $g = new FakeGateway($refuse));
        $this->app->forgetInstance(\App\Services\SmsService::class);
        return $g;
    }

    private function draft(array $s, array $audience = ['type' => 'all_parents'], string $body = 'Camp on Friday', array $more = []): int
    {
        return $this->api('POST', $s['host'], 'sms/campaigns', $s['admin'], $more + ['title' => 'Camp', 'body' => $body, 'audience' => $audience])->assertSuccessful()->json('data.id');
    }

    private function call_(array $s, int $id, string $what, array $body = []) { return $this->api('POST', $s['host'], "sms/campaigns/{$id}/{$what}", $s['admin'], $body); }

    /** the queued jobs of a class, run once each */
    private function work(array $s, string $job): int
    {
        $jobs = Queue::pushed($job);
        Queue::fake();
        foreach ($jobs as $j) Tenancy::as($s['i']->fresh(), fn () => $this->app->call([$j, 'handle']));
        return $jobs->count();
    }

    private function at(string $time): void { Carbon::setTestNow(Carbon::parse($time, 'Asia/Dhaka')->setTimezone(config('app.timezone'))); }

    public function test_the_estimate_counts_phones_once_and_the_parts_with_the_suffix(): void
    {
        $s = $this->open('cmpest');
        Tenancy::as($s['i'], fn () => app(\App\Services\StudentService::class)->create(['name' => 'Third', 'guardian_phone' => '01711000001'], $s['a'], ['roll_no' => 3]));
        $e = $this->call_($s, $this->draft($s), 'estimate')->assertOk()->json('data');
        $this->assertSame([2, 2, '0.80', '100.00', true, false, 0, 0], [$e['recipients'], $e['parts'], $e['cost'], $e['balance'], $e['enough'], $e['typed'], $e['refused'], $e['no_number']]);
        $this->assertSame('Camp on Friday', $e['sample']);
        // the suffix " -Rt" takes a text of 69 Unicode letters over the first part (70)
        $this->assertSame(4, $this->call_($s, $this->draft($s, body: str_repeat('ক', 69)), 'estimate')->json('data.parts'));
        // the own API: no suffix, no cost
        $s['i']->forceFill(['sms_own_enabled' => true, 'sms_api_key' => 'k', 'sms_sender_id' => 'OWN', 'sms_balance' => '0.00'])->save();
        $e = $this->call_($s, $this->draft($s, body: str_repeat('ক', 69)), 'estimate')->json('data');
        $this->assertSame([2, null, true, true], [$e['parts'], $e['cost'], $e['own_route'], $e['enough']]);
    }

    public function test_audiences_and_their_words(): void
    {
        $s = $this->open('cmpaud');
        $g = $this->gateway();
        $id = $this->draft($s, body: 'Dear {guardian_name}: {student_name}, {batch}, {date}');
        $this->call_($s, $id, 'send')->assertOk()->assertJsonPath('data.status', 'sending');
        $this->work($s, RunSmsCampaignJob::class);
        $this->assertSame(2, $this->work($s, SendCampaignSmsJob::class));
        $texts = collect($g->sent)->pluck('text', 'phone');
        $this->assertStringContainsString('Mine, Sister, A, B, 10/03/2030', $texts['01711000001'], 'two children, one SMS');
        $this->assertStringContainsString('Other, A', $texts['01711000002']);

        $count = fn (array $a, string $body = 'x') => $this->call_($s, $this->draft($s, $a, $body), 'estimate')->json('data.recipients');
        $this->assertSame([2, 1, 2], [$count(['type' => 'batch', 'ids' => [$s['a']->id]]), $count(['type' => 'batch', 'ids' => [$s['b']->id]]), $count(['type' => 'program', 'ids' => [$s['p']->id]])]);

        // guardians with dues: only those, with the sum of the children
        Tenancy::as($s['i'], function () use ($s) {
            FeeCategory::create(['name' => 'Session', 'amount' => '150.50', 'frequency' => 'once', 'applicable_to' => 'all']);
            app(\App\Services\FeeService::class)->collect($s['other'], app(\App\Services\FeeService::class)->dueLines($s['other'])->map(fn ($l) => ['key' => $l['key']])->all());
        });
        $e = $this->call_($s, $this->draft($s, ['type' => 'dues'], 'Due {due_amount}'), 'estimate')->json('data');
        $this->assertSame([1, 'Due 301.00'], [$e['recipients'], $e['sample']]);

        // staff: teachers and the staff list; nothing about a child
        $s['karimUser']->forceFill(['phone' => '01811000001'])->save();
        Tenancy::as($s['i'], function () {
            StaffMember::create(['name' => 'Guard', 'employee_id' => 'G-1', 'phone' => '01811000002', 'status' => 'active']);
            StaffMember::create(['name' => 'Left', 'employee_id' => 'G-2', 'phone' => '01811000003', 'status' => 'inactive']);
            StaffMember::create(['name' => 'Bad', 'employee_id' => 'G-3', 'phone' => '12345', 'status' => 'active']);
        });
        $e = $this->call_($s, $this->draft($s, ['type' => 'staff'], '{short_name}: meeting'), 'estimate')->json('data');
        $this->assertSame([2, 2, 'Rt: meeting'], [$e['recipients'], $e['no_number'], $e['sample']]);      // no number: the other teacher and "Bad"

        $bad = fn (array $body) => $this->api('POST', $s['host'], 'sms/campaigns', $s['admin'], $body + ['title' => 'T', 'body' => 'x', 'audience' => ['type' => 'all_parents']])->assertStatus(422);
        $bad(['audience' => ['type' => 'staff'], 'body' => '{student_name}']);
        $bad(['body' => 'Due {due_amount}']);
        $bad(['body' => '{nothing}']);
        $bad(['body' => 'a <b>tag</b>']);
        $bad(['audience' => ['type' => 'batch', 'ids' => []]]);
        $bad(['audience' => ['type' => 'batch', 'ids' => [999999]]]);
        $bad(['audience' => ['type' => 'everyone']]);
    }

    public function test_sending_charges_the_wallet_counts_and_reports(): void
    {
        $s = $this->open('cmpsend');
        $g = $this->gateway();
        $id = $this->draft($s);
        $this->assertSame([], $g->sent, 'a draft sends nothing');
        $this->call_($s, $id, 'send')->assertOk();
        $this->call_($s, $id, 'send')->assertStatus(409);
        $this->work($s, RunSmsCampaignJob::class);
        $this->work($s, SendCampaignSmsJob::class);
        $this->assertCount(2, $g->sent);
        $this->assertSame('99.20', $s['i']->fresh()->sms_balance);
        $r = $this->api('GET', $s['host'], "sms/campaigns/{$id}/report", $s['admin'])->assertOk()->json();
        $this->assertSame(['done', 2, 0, '0.80', 2], [$r['data']['campaign']['status'], $r['data']['campaign']['sent'], $r['data']['campaign']['failed'], $r['data']['cost'], $r['meta']['total']]);
        $this->assertSame(0, $this->api('GET', $s['host'], "sms/campaigns/{$id}/report?status=failed", $s['admin'])->json('meta.total'));
        $this->assertSame(1, $this->api('GET', $s['host'], 'sms/campaigns', $s['admin'])->json('meta.total'));
        Tenancy::as($s['i'], fn () => $this->assertSame([1, 2], [AuditLog::where('action', 'sms_campaign.sent')->count(), SmsCreditTransaction::where('type', 'usage')->count()]));
        $this->call_($s, $id, 'cancel')->assertStatus(409);
    }

    public function test_a_short_wallet_a_switched_off_sms_and_an_empty_list_block_it(): void
    {
        $s = $this->open('cmpblock', ['sms_balance' => '0.79']);
        $id = $this->draft($s);
        $this->assertFalse($this->call_($s, $id, 'estimate')->json('data.enough'));
        $this->call_($s, $id, 'send')->assertStatus(402)->assertJsonPath('error', 'sms_quota_exceeded');
        $s['i']->forceFill(['sms_balance' => '9.00', 'sms_universal_enabled' => false])->save();
        $this->call_($s, $id, 'send')->assertStatus(409)->assertJsonPath('error', 'sms_disabled');
        $s['i']->forceFill(['sms_universal_enabled' => true, 'settings' => ['sms' => ['daily_cap' => 1]] + $s['i']->settings])->save();
        $this->call_($s, $id, 'send')->assertOk();
        $this->call_($s, $next = $this->draft($s), 'send')->assertOk();      // the owner: no limit a day, whatever the settings hold
        $this->call_($s, $this->draft($s), 'schedule', ['scheduled_at' => '2030-03-11T10:00'])->assertOk();
        $this->call_($s, $this->draft($s, ['type' => 'dues']), 'send')->assertStatus(422)->assertJsonPath('error', 'sms_campaign_empty');
    }

    public function test_from_five_hundred_recipients_on_the_number_is_typed(): void
    {
        $s = $this->open('cmpmany', ['sms_balance' => '1000.00']);
        Tenancy::as($s['i'], function () use ($s) {
            foreach (range(1, 498) as $n) {      // two guardians are there already
                $st = \App\Models\Student::create(['student_id' => "M-{$n}", 'guardian_phone' => sprintf('0191%07d', $n), 'status' => 'active']);
                \App\Models\Enrollment::create(['student_id' => $st->id, 'program_id' => $s['p']->id, 'batch_id' => $s['a']->id, 'status' => 'active', 'enrolled_at' => '2030-01-01']);
            }
        });
        $id = $this->draft($s);
        $this->assertTrue($this->call_($s, $id, 'estimate')->json('data.typed'));
        $this->call_($s, $id, 'send')->assertStatus(422)->assertJsonValidationErrors('confirm');
        $this->call_($s, $id, 'send', ['confirm' => '499'])->assertStatus(422);
        $this->call_($s, $id, 'send', ['confirm' => '৫০০'])->assertOk();
    }

    public function test_quiet_hours(): void
    {
        $s = $this->open('cmpquiet');
        Tenancy::as($s['i'], function () {
            $c = app(SmsCampaigns::class);
            foreach (['22:00' => true, '23:30' => true, '06:59' => true, '07:00' => false, '21:59' => false] as $t => $quiet) $this->assertSame($quiet, $c->isQuiet(Carbon::parse("2030-03-10 {$t}", 'Asia/Dhaka')), $t);
            $this->assertSame('2030-03-11 07:00', $c->afterQuiet(Carbon::parse('2030-03-10 23:30', 'Asia/Dhaka'))->format('Y-m-d H:i'));
            $this->assertSame('2030-03-10 07:00', $c->afterQuiet(Carbon::parse('2030-03-10 06:59', 'Asia/Dhaka'))->format('Y-m-d H:i'));
        });
        $g = $this->gateway();
        $this->at('2030-03-10 22:30');
        $this->call_($s, $id = $this->draft($s), 'send')->assertOk()->assertJsonPath('data.status', 'scheduled');
        $this->artisan('sms:dispatch');
        Queue::assertNothingPushed();
        $this->at('2030-03-11 07:00');
        $this->artisan('sms:dispatch');
        $this->work($s, RunSmsCampaignJob::class);
        // what is left at 22:00 waits for the morning and is not lost
        $this->at('2030-03-11 22:00');
        $this->assertSame(2, $this->work($s, SendCampaignSmsJob::class));
        $this->assertSame([], $g->sent);
        Queue::assertPushed(SendCampaignSmsJob::class, fn ($j) => $j->try === 1 && Carbon::instance($j->delay)->setTimezone('Asia/Dhaka')->format('d H:i') === '12 07:00');
        $this->at('2030-03-12 07:00');
        $this->work($s, SendCampaignSmsJob::class);
        $this->assertCount(2, $g->sent);
    }

    public function test_a_set_time_and_cancelling(): void
    {
        $s = $this->open('cmptime');
        $g = $this->gateway();
        $id = $this->draft($s);
        $this->call_($s, $id, 'schedule', ['scheduled_at' => '2030-03-10T10:01'])->assertStatus(422)->assertJsonValidationErrors('scheduled_at');
        $this->call_($s, $id, 'schedule', ['scheduled_at' => '2032-03-10T10:01'])->assertStatus(422);
        $this->call_($s, $id, 'schedule', ['scheduled_at' => '2030-03-10T12:00'])->assertOk()->assertJsonPath('data.status', 'scheduled');
        $this->api('POST', $s['host'], 'sms/campaigns', $s['admin'], ['id' => $id, 'title' => 'T', 'body' => 'x', 'audience' => ['type' => 'staff']])->assertNotFound();      // no longer a draft
        $this->at('2030-03-10 11:59');
        $this->artisan('sms:dispatch');
        Queue::assertNothingPushed();
        $this->at('2030-03-10 12:00');
        $this->artisan('sms:dispatch');
        $this->artisan('sms:dispatch');
        $this->assertSame(1, $this->work($s, RunSmsCampaignJob::class), 'started once');
        // cancelled while it runs: the rest does not go
        $jobs = Queue::pushed(SendCampaignSmsJob::class);
        Tenancy::as($s['i'], fn () => $this->app->call([$jobs[0], 'handle']));
        $this->call_($s, $id, 'cancel')->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.sent', 1);
        Tenancy::as($s['i'], fn () => $this->app->call([$jobs[1], 'handle']));
        $this->assertCount(1, $g->sent);

        // cancelled before its time
        $this->call_($s, $two = $this->draft($s), 'schedule', ['scheduled_at' => '2030-03-10T13:00'])->assertOk();
        $this->call_($s, $two, 'cancel')->assertOk();
        $this->at('2030-03-10 13:00');
        Queue::fake();
        $this->artisan('sms:dispatch');
        Queue::assertNothingPushed();

        // the wallet was used up before the time came: nothing goes, and the list says why
        $this->call_($s, $three = $this->draft($s), 'schedule', ['scheduled_at' => '2030-03-10T14:00'])->assertOk();
        $s['i']->fresh()->forceFill(['sms_balance' => '0.40'])->save();
        $this->at('2030-03-10 14:00');
        $this->artisan('sms:dispatch');
        $this->work($s, RunSmsCampaignJob::class);
        Queue::assertNothingPushed();
        $this->assertSame(['cancelled', 'balance'], array_values(array_intersect_key($this->api('GET', $s['host'], "sms/campaigns/{$three}/report", $s['admin'])->json('data.campaign'), ['status' => 1, 'stopped' => 1])));
    }

    public function test_a_refusing_gateway_is_asked_three_more_times(): void
    {
        $s = $this->open('cmpretry');
        $g = $this->gateway(['*']);
        $id = $this->draft($s, ['type' => 'batch', 'ids' => [$s['b']->id]]);
        $this->call_($s, $id, 'send')->assertOk();
        $this->work($s, RunSmsCampaignJob::class);
        foreach ([5, 15, 60] as $n => $minutes) {
            $this->work($s, SendCampaignSmsJob::class);
            Queue::assertPushed(SendCampaignSmsJob::class, fn ($j) => $j->try === $n + 2 && (int) round(now()->diffInMinutes($j->delay)) === $minutes);
            Tenancy::as($s['i'], fn () => $this->assertSame('sending', SmsCampaign::find($id)->status));
        }
        $this->work($s, SendCampaignSmsJob::class);
        Queue::assertNothingPushed();
        $this->assertCount(4, $g->sent);
        Tenancy::as($s['i'], function () use ($id) {
            $c = SmsCampaign::find($id);
            $this->assertSame(['done', 0, 1, 4], [$c->status, $c->sent_count, $c->failed_count, SmsLog::where('campaign_id', $id)->where('status', 'failed')->count()]);
        });
        $this->assertSame('100.00', $s['i']->fresh()->sms_balance, 'a refused SMS costs nothing');
        $this->assertSame(1, $this->api('GET', $s['host'], "sms/campaigns/{$id}/report?status=failed", $s['admin'])->json('meta.total'), 'one phone, one line');
    }

    public function test_a_phone_that_switched_sms_off_gets_none_and_an_emptied_wallet_is_reported(): void
    {
        $s = $this->open('cmpcons');
        $g = $this->gateway();
        Tenancy::as($s['i'], fn () => Consent::create(['student_id' => $s['sister']->id, 'type' => 'sms', 'status' => 'revoked', 'method' => 'portal', 'revoked_at' => now(), 'guardian_phone' => '01711000001']));
        $id = $this->draft($s);
        $e = $this->call_($s, $id, 'estimate')->json('data');
        $this->assertSame([1, 1], [$e['recipients'], $e['refused']]);
        $this->call_($s, $id, 'send')->assertOk();
        $this->work($s, RunSmsCampaignJob::class);
        $this->work($s, SendCampaignSmsJob::class);
        $this->assertSame(['01711000002'], array_column($g->sent, 'phone'));

        $this->call_($s, $id = $this->draft($s), 'send')->assertOk();
        $this->work($s, RunSmsCampaignJob::class);
        $s['i']->fresh()->forceFill(['sms_balance' => '0.00'])->save();
        $this->work($s, SendCampaignSmsJob::class);
        Queue::assertNothingPushed();
        $r = $this->api('GET', $s['host'], "sms/campaigns/{$id}/report", $s['admin'])->json('data');
        $this->assertSame(['done', 1, 'sms_quota_exceeded'], [$r['campaign']['status'], $r['campaign']['failed'], $r['rows'][0]['error']]);
    }

    public function test_only_the_admin_or_a_ticked_person_and_only_the_own_institution(): void
    {
        $s = $this->open('cmpwho');
        $o = $this->open('cmpother');
        $id = $this->draft($s);
        $this->assertSame([], $this->api('GET', $o['host'], 'sms/campaigns', $o['admin'])->json('data.campaigns'));
        foreach (['estimate', 'send', 'cancel'] as $w) $this->api('POST', $o['host'], "sms/campaigns/{$id}/{$w}", $o['admin'])->assertNotFound();
        $this->api('GET', $o['host'], "sms/campaigns/{$id}/report", $o['admin'])->assertNotFound();
        $this->api('POST', $o['host'], 'sms/campaigns', $o['admin'], ['id' => $id, 'title' => 'T', 'body' => 'x', 'audience' => ['type' => 'staff']])->assertNotFound();
        $foreign = Tenancy::as($s['i'], fn () => SmsTemplate::create(['code' => 'own_x', 'name' => 'x', 'category' => 'promotional', 'body' => ['bn' => 'x'], 'is_system' => false, 'is_active' => true])->id);
        $this->api('POST', $o['host'], 'sms/campaigns', $o['admin'], ['template_id' => $foreign, 'title' => 'T', 'body' => 'x', 'audience' => ['type' => 'staff']])->assertNotFound();
        $this->assertSame('x', $this->api('GET', $s['host'], 'sms/campaigns', $s['admin'])->json('data.options.templates.0.text'));

        $t = $s['karimUser'];
        $this->panel('GET', $s['host'], 'sms/campaigns', $t)->assertForbidden();
        $this->tick($t, ['sms-campaigns' => 'view']);
        $this->panel('GET', $s['host'], 'sms/campaigns', $t)->assertOk();
        $this->panel('POST', $s['host'], "sms/campaigns/{$id}/send", $t)->assertForbidden();
        $this->tick($t, ['sms-campaigns' => 'edit']);
        $this->panel('POST', $s['host'], 'sms/templates/preview', $t, ['locale' => 'bn', 'text' => 'x'])->assertOk();
        $this->panel('POST', $s['host'], "sms/campaigns/{$id}/send", $t)->assertOk();
    }
}
