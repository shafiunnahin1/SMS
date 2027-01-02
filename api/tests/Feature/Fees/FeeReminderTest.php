<?php

namespace Tests\Feature\Fees;

use App\Jobs\{RunSmsCampaignJob, SendCampaignSmsJob, SendDueBellsJob};
use App\Models\{AuditLog, FeeCategory, PlatformSetting, SmsCampaign, User};
use App\Services\Sms\{SmsCampaigns, SmsGateway};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Exams\ExamFixture;
use Tests\Feature\Sms\FakeGateway;
use Tests\TestCase;

// D377 DUE.1: the bell and push first, the SMS after some days only to who has not opened it; or at once to all; or none. Who has paid gets nothing.
// The fixture: Mine and Sister have one guardian (…001), Other another one (…002).
class FeeReminderTest extends TestCase
{
    use RefreshDatabase, ExamFixture, \Tests\Feature\Access\PanelRequests;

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

    private function post_(array $s, array $body = [], string $path = '') { return $this->api('POST', $s['host'], "fees/reminders{$path}", $s['admin'], $body); }

    private function remind(array $s, string $sms, array $more = []): int { return $this->post_($s, $more + ['ids' => $s['ids'], 'sms' => $sms])->assertCreated()->json('data.id'); }

    private function work(array $s): void
    {
        foreach ([SendDueBellsJob::class, RunSmsCampaignJob::class, SendCampaignSmsJob::class] as $job) {
            foreach (Queue::pushed($job) as $j) Tenancy::as($s['i']->fresh(), fn () => $this->app->call([$j, 'handle']));
        }
        Queue::fake();
    }

    private function sweep(array $s): void { Tenancy::as($s['i']->fresh(), fn () => app(SmsCampaigns::class)->sweep()); $this->work($s); }

    private function bells(User $u) { return $u->fresh()->notifications()->get()->where('data.type', 'fee_due_reminder'); }

    private function pay(array $s, $student): void
    {
        $key = $this->api('GET', $s['host'], "fees/dues?student_id={$student->id}", $s['admin'])->json('data.lines.0.key');
        $this->api('POST', $s['host'], 'fees/collect', $s['admin'], ['student_id' => $student->id, 'keys' => [$key], 'paid' => '150.50', 'payment_method' => 'cash'])->assertCreated();
        Queue::fake();
    }

    public function test_the_list_and_the_cost_before_anything_goes(): void
    {
        $s = $this->open('duelist');
        $list = fn (string $q) => $this->api('GET', $s['host'], "fees/reminders/students?{$q}", $s['admin']);
        $rows = $list("program_id={$s['p']->id}")->assertOk()->json('data');
        $this->assertSame([['Mine', '150.50', true, null], ['Other', '150.50', true, null], ['Sister', '150.50', true, null]], array_map(fn ($r) => [$r['name'], $r['due'], $r['account'], $r['last_at']], $rows));
        $this->assertCount(1, $list("program_id={$s['p']->id}&batch_id={$s['b']->id}")->json('data'));
        $this->assertCount(0, $list("program_id={$s['p']->id}&min=151")->json('data'));
        $list('')->assertStatus(422);
        $e = $this->post_($s, ['ids' => $s['ids']], '/estimate')->assertOk()->json('data');
        $this->assertSame([3, 2, 2, '0.80', '100.00', true], [$e['students'], $e['accounts'], $e['recipients'], $e['cost'], $e['balance'], $e['enabled']]);
        $this->assertStringContainsString('Mine, Sister-এর মোট বকেয়া 301.00 টাকা', $e['sample']);
        $this->assertSame(0, Tenancy::as($s['i'], fn () => SmsCampaign::count()));
        $this->remind($s, 'none');
        $this->assertNotNull($list("batch_id={$s['b']->id}")->json('data.0.last_at'));
        $this->pay($s, $s['sister']);
        $this->assertCount(0, $list("batch_id={$s['b']->id}")->json('data'), 'paid');
    }

    public function test_the_bell_first_then_sms_only_to_who_has_not_seen_it(): void
    {
        $s = $this->open('dueseen');
        $id = $this->remind($s, 'unseen');
        $this->post_($s, ['ids' => $s['ids'], 'sms' => 'unseen'])->assertStatus(409)->assertJsonPath('error', 'fee_reminder_repeated');
        $this->work($s);
        $this->assertSame([], $s['g']->sent, 'no SMS yet');
        $this->assertSame([1, 1], [$this->bells($s['parent'])->count(), $this->bells($s['parent2'])->count()]);
        $this->assertSame('Mine, Sister-এর মোট বকেয়া 301.00 টাকা। অনুগ্রহ করে পরিশোধ করুন।', $this->bells($s['parent'])->first()->data['body']);
        $c = Tenancy::as($s['i'], fn () => SmsCampaign::find($id));
        $this->assertSame(['scheduled', '2030-03-12 10:00'], [$c->status, $c->scheduled_at->setTimezone('Asia/Dhaka')->format('Y-m-d H:i')], 'two days unless chosen');

        $this->bells($s['parent'])->first()->markAsRead();
        $this->at('2030-03-12 09:59');
        $this->sweep($s);
        $this->assertSame([], $s['g']->sent);
        $this->at('2030-03-12 10:00');
        $this->sweep($s);
        $this->assertSame(['01711000002'], array_column($s['g']->sent, 'phone'));
        $r = $this->api('GET', $s['host'], "fees/reminders/{$id}/report", $s['admin'])->assertOk()->json('data');
        $this->assertSame([2, 1, 1, 'done', '0.40', false], [$r['told'], $r['seen'], $r['campaign']['sent'], $r['campaign']['status'], $r['cost'], $r['campaign']['rest_open']]);
        $people = fn (string $q) => array_column($this->api('GET', $s['host'], "fees/reminders/{$id}/people{$q}", $s['admin'])->assertOk()->json('data'), 'name');
        $this->assertEqualsCanonicalizing(['Mine', 'Sister'], $people('?seen=yes'));
        $this->assertSame(['Other'], $people('?seen=no'));
        $this->post_($s, [], "/{$id}/sms")->assertStatus(409);
        Tenancy::as($s['i'], function () {
            $a = AuditLog::where('action', 'fee_reminder.sent')->sole();
            $this->assertEquals(['students' => 3, 'sms' => 'unseen'], $a->new_data, 'no name, phone or amount');
        });
    }

    public function test_who_pays_in_the_meantime_gets_no_sms_and_the_waiting_sms_can_be_cancelled(): void
    {
        $s = $this->open('duepaid');
        $id = $this->remind($s, 'unseen', ['days' => 5]);
        $this->work($s);
        $this->pay($s, $s['other']);
        $this->at('2030-03-15 10:00');
        $this->sweep($s);
        $this->assertSame(['01711000001'], array_column($s['g']->sent, 'phone'));

        $this->at('2030-03-20 10:00');
        $next = $this->remind($s, 'unseen');
        $this->assertSame(2, Tenancy::as($s['i'], fn () => count(SmsCampaign::find($next)->audience['ids'])), 'who has paid is not in it');
        $this->work($s);
        $this->post_($s, [], "/{$next}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->at('2030-03-25 10:00');
        $this->sweep($s);
        $this->assertCount(1, $s['g']->sent);
        // everybody has seen it: the run ends with no SMS
        $third = $this->remind($s, 'unseen');
        $this->work($s);
        $s['parent']->fresh()->unreadNotifications->markAsRead();
        $this->at('2030-03-27 10:00');
        $this->sweep($s);
        $this->assertCount(1, $s['g']->sent);
        $this->assertSame('done', Tenancy::as($s['i'], fn () => SmsCampaign::find($third)->status));
        $this->post_($s, ['ids' => [$s['other']->id], 'sms' => 'none'])->assertStatus(422)->assertJsonPath('error', 'sms_campaign_empty');
        $this->post_($s, ['ids' => $s['ids'], 'sms' => 'unseen', 'days' => 8])->assertStatus(422);
    }

    public function test_only_the_bell_and_later_the_rest_by_one_press(): void
    {
        $s = $this->open('duerest');
        $id = $this->remind($s, 'none');
        $this->work($s);
        $this->at('2030-03-11 23:00');
        $this->sweep($s);
        $this->bells($s['parent2'])->first()->markAsRead();
        $this->assertSame([1, '0.40'], array_values(array_intersect_key($this->post_($s, [], "/{$id}/estimate")->assertOk()->json('data'), ['recipients' => 1, 'cost' => 1])));
        $this->post_($s, [], "/{$id}/sms")->assertOk()->assertJsonPath('data.status', 'scheduled');      // at night it waits for 07:00
        $this->sweep($s);
        $this->assertSame([], $s['g']->sent);
        $this->at('2030-03-12 07:00');
        $this->sweep($s);
        $this->assertSame(['01711000001'], array_column($s['g']->sent, 'phone'));
    }

    public function test_at_once_to_all_the_wallet_and_who_may(): void
    {
        $s = $this->open('duenow', '0.40');
        $this->post_($s, ['ids' => $s['ids'], 'sms' => 'now'])->assertStatus(402)->assertJsonPath('error', 'sms_quota_exceeded');
        $late = $this->remind($s, 'unseen', ['days' => 1]);
        $this->work($s);
        $this->at('2030-03-11 10:00');
        $this->sweep($s);
        $this->assertSame([], $s['g']->sent, 'a wallet that cannot pay for all sends none');
        $this->assertSame('balance', $this->api('GET', $s['host'], "fees/reminders/{$late}/report", $s['admin'])->json('data.campaign.stopped'));
        $s['i']->fresh()->forceFill(['sms_balance' => '10.00'])->save();
        $this->post_($s, [], "/{$late}/sms")->assertOk()->assertJsonPath('data.status', 'sending');       // the wallet is filled: by hand it can go
        $this->work($s);
        $this->assertCount(2, $s['g']->sent);
        $s['g']->sent = [];
        $this->remind($s, 'now');
        $this->work($s);
        $this->assertEqualsCanonicalizing(['01711000001', '01711000002'], array_column($s['g']->sent, 'phone'));

        $this->at('2030-03-13 10:00');
        $s['i']->fresh()->forceFill(['sms_universal_enabled' => false])->save();
        $this->post_($s, ['ids' => $s['ids'], 'sms' => 'unseen'])->assertStatus(409)->assertJsonPath('error', 'sms_disabled');
        $this->remind($s, 'none');                          // the bell needs no SMS
        $t = $s['karimUser'];
        $this->panel('GET', $s['host'], 'fees/reminders', $t)->assertForbidden();
        $this->tick($t, ['fee-reminders' => 'view']);
        $this->panel('GET', $s['host'], 'fees/reminders', $t)->assertOk();
        $this->panel('POST', $s['host'], 'fees/reminders', $t, ['ids' => $s['ids'], 'sms' => 'none'])->assertForbidden();
        $this->tick($t, ['fee-reminders' => 'edit']);
        $this->at('2030-03-13 11:00');
        $this->panel('POST', $s['host'], 'fees/reminders', $t, ['ids' => $s['ids'], 'sms' => 'none'])->assertCreated();
    }
}
