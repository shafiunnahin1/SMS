<?php

namespace Tests\Feature\Sms;

use App\Jobs\{RunSmsCampaignJob, SendCampaignSmsJob, SendPushJob};
use App\Models\{AuditLog, Consent, PlatformSetting, SmsCampaign, SmsTemplate};
use App\Services\Sms\SmsGateway;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D374 (6) CPL.3, communication-plus.md sections 4 and 7 (EmergencyBypassTest): the cost first, a typed word, then at once - also at night and
// to a phone that switched ordinary SMS off -, by bell too; a short wallet sends what it can and lists the rest; one "all is well".
class SmsEmergencyTest extends TestCase
{
    use RefreshDatabase, ExamFixture, \Tests\Feature\Access\PanelRequests;

    private const ALL = ['type' => 'all_parents'];

    private function open(string $slug, string $balance = '100.00'): array
    {
        Carbon::setTestNow(Carbon::parse('2030-03-10 23:30', 'Asia/Dhaka')->setTimezone(config('app.timezone')));
        $s = $this->school($slug);
        $s['i']->forceFill(['sms_universal_enabled' => true, 'sms_own_enabled' => false, 'sms_balance' => $balance, 'settings' => ['sms_short_name' => 'Rt'] + ($s['i']->settings ?? [])])->save();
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

    private function send(array $s, array $more = [])
    {
        return $this->api('POST', $s['host'], 'sms/emergency', $s['admin'], $more + ['body' => 'School closed now', 'audience' => self::ALL, 'confirm_word' => 'জরুরি']);
    }

    private function work(array $s): void
    {
        foreach ([RunSmsCampaignJob::class, SendCampaignSmsJob::class] as $job) {
            foreach (Queue::pushed($job) as $j) {
                if ($job === SendCampaignSmsJob::class) $this->assertSame('sms', $j->queue, 'before every campaign SMS');
                Tenancy::as($s['i']->fresh(), fn () => $this->app->call([$j, 'handle']));
            }
        }
        Queue::fake();
    }

    private function bells($user, string $title): int { return $user->fresh()->notifications()->get()->where('data.type', 'emergency_alert')->where('data.title', $title)->count(); }

    public function test_it_goes_at_night_and_past_a_refusal_with_a_bell_and_is_in_the_audit_log(): void
    {
        $s = $this->open('emgnight');
        $g = $this->gateway();
        Tenancy::as($s['i'], fn () => Consent::create(['student_id' => $s['mine']->id, 'type' => 'sms', 'status' => 'revoked', 'method' => 'portal', 'revoked_at' => now(), 'guardian_phone' => '01711000001']));
        $e = $this->api('POST', $s['host'], 'sms/emergency/estimate', $s['admin'], ['body' => 'School closed now', 'audience' => self::ALL])->assertOk()->json('data');
        $this->assertSame([2, 2, '0.80', 2, 2], [$e['recipients'], $e['parts'], $e['cost'], $e['payable'], $e['accounts']]);
        $this->assertSame(0, Tenancy::as($s['i'], fn () => SmsCampaign::count()), 'an estimate keeps nothing');

        $this->send($s, ['confirm_word' => 'yes'])->assertStatus(422)->assertJsonValidationErrors('confirm_word');
        $id = $this->send($s)->assertCreated()->json('data.id');
        $this->send($s)->assertStatus(409)->assertJsonPath('error', 'sms_emergency_repeated');
        $this->work($s);
        $this->assertEqualsCanonicalizing(['01711000001', '01711000002'], array_column($g->sent, 'phone'));
        $this->assertSame([1, 0], [$this->bells($s['parent'], 'জরুরি বার্তা'), $this->bells($s['karimUser'], 'জরুরি বার্তা')]);
        $this->assertSame('School closed now', $s['parent']->notifications()->get()->firstWhere('data.type', 'emergency_alert')->data['body']);
        $this->assertSame('99.20', $s['i']->fresh()->sms_balance);
        Tenancy::as($s['i'], function () use ($id) {
            $a = AuditLog::where('action', 'sms_emergency.sent')->sole();
            $this->assertSame([$id, 2], [(int) $a->model_id, $a->new_data['recipients']]);
            $this->assertSame('done', SmsCampaign::find($id)->status);
        });
        $this->assertSame(0, $this->api('GET', $s['host'], 'sms/campaigns', $s['admin'])->json('meta.total'), 'the campaigns page does not show it');
        $this->api('POST', $s['host'], "sms/campaigns/{$id}/cancel", $s['admin'])->assertNotFound();
    }

    public function test_a_short_wallet_sends_what_it_can_and_lists_the_rest(): void
    {
        $s = $this->open('emgshort', '0.40');
        $g = $this->gateway();
        $this->assertSame(1, $this->api('POST', $s['host'], 'sms/emergency/estimate', $s['admin'], ['body' => 'x', 'audience' => self::ALL])->json('data.payable'));
        $id = $this->send($s)->assertCreated()->json('data.id');
        $this->work($s);
        $this->assertCount(1, $g->sent);
        $r = $this->api('GET', $s['host'], "sms/emergency/{$id}/report?status=failed", $s['admin'])->assertOk()->json('data');
        $this->assertSame([1, 'sms_quota_exceeded', 1, 1], [count($r['rows']), $r['rows'][0]['error'], $r['campaign']['sent'], $r['campaign']['failed']]);
        $this->assertSame(1, $this->bells($s['parent'], 'জরুরি বার্তা'), 'the bell goes whatever the wallet holds');
    }

    public function test_all_is_well_goes_once_to_the_same_phones_and_ends_the_first(): void
    {
        $s = $this->open('emgclear');
        $g = $this->gateway(['*']);
        $id = $this->send($s)->json('data.id');
        $this->work($s);                                    // refused: both phones would be tried again
        $this->assertSame('sending', Tenancy::as($s['i'], fn () => SmsCampaign::find($id)->status));
        Tenancy::as($s['i'], fn () => app(\App\Services\StudentService::class)->create(['name' => 'New', 'guardian_phone' => '01711000009'], $s['a'], ['roll_no' => 9]));
        Queue::fake();
        $this->assertSame([null, 2], array_values(array_intersect_key($this->api('GET', $s['host'], "sms/emergency/{$id}/report", $s['admin'])->json('data.all_clear'), ['sent_at' => 1, 'recipients' => 1])));
        $retry = new SendCampaignSmsJob($id, '01711000002', 'School closed now', $s['i']->id, 2);
        $clear = $this->api('POST', $s['host'], "sms/emergency/{$id}/all-clear", $s['admin'])->assertCreated()->assertJsonPath('data.is_clear', true)->json('data.id');
        $this->api('POST', $s['host'], "sms/emergency/{$id}/all-clear", $s['admin'])->assertStatus(409);
        $this->api('POST', $s['host'], "sms/emergency/{$clear}/all-clear", $s['admin'])->assertStatus(409);
        [$g->sent, $g->refuse] = [[], []];
        $this->work($s);
        Tenancy::as($s['i']->fresh(), fn () => $this->app->call([$retry, 'handle']));       // the alarm never comes after the all-clear
        $this->assertSame(['01711000001', '01711000002'], collect($g->sent)->pluck('phone')->sort()->values()->all());
        foreach ($g->sent as $m) $this->assertStringContainsString('পরিস্থিতি এখন স্বাভাবিক। সব ঠিক আছে।', $m['text']);
        $this->assertSame(1, $this->bells($s['parent'], 'সব ঠিক আছে'));
        Tenancy::as($s['i'], fn () => $this->assertSame(1, AuditLog::where('action', 'sms_emergency.all_clear')->count()));
    }

    public function test_texts_people_and_who_may(): void
    {
        $s = $this->open('emgwho');
        $g = $this->gateway();
        Tenancy::as($s['i'], function () {
            foreach (['Closed' => '{short_name}: closed', 'Child' => '{student_name} is ill'] as $name => $text) {
                SmsTemplate::create(['code' => 'own_' . strtolower($name), 'name' => $name, 'body' => ['bn' => $text], 'category' => 'emergency', 'is_system' => false, 'is_active' => true]);
            }
        });
        $this->assertSame(['Closed'], array_column($this->api('GET', $s['host'], 'sms/emergency', $s['admin'])->assertOk()->json('data.options.templates'), 'name'), 'one text for all, so no child\'s name');
        $this->send($s, ['body' => '{student_name}'])->assertStatus(422);
        $this->send($s, ['audience' => ['type' => 'batch', 'ids' => [999999]]])->assertStatus(422);
        $this->send($s, ['audience' => ['type' => 'dues']])->assertStatus(422)->assertJsonPath('error', 'sms_campaign_empty');
        $s['i']->forceFill(['sms_universal_enabled' => false])->save();
        $this->send($s)->assertStatus(409)->assertJsonPath('error', 'sms_disabled');
        $s['i']->forceFill(['sms_universal_enabled' => true])->save();
        // the staff: by bell also without a usable number
        $this->send($s, ['audience' => ['type' => 'staff'], 'confirm_word' => 'EMERGENCY'])->assertCreated();
        $this->work($s);
        $this->assertSame([1, 1, 0], [$this->bells($s['karimUser'], 'জরুরি বার্তা'), $this->bells($s['otherUser'], 'জরুরি বার্তা'), $this->bells($s['parent'], 'জরুরি বার্তা')]);
        // whoever holds the page; "view" reads only
        $t = $s['karimUser'];
        $this->tick($t, ['emergency' => 'view']);
        $this->panel('GET', $s['host'], 'sms/emergency', $t)->assertOk();
        $this->panel('POST', $s['host'], 'sms/emergency/estimate', $t, ['body' => 'x', 'audience' => self::ALL])->assertForbidden();
        $this->tick($t, ['emergency' => 'edit']);
        $this->panel('POST', $s['host'], 'sms/emergency', $t, ['body' => 'x', 'audience' => self::ALL, 'confirm_word' => 'emergency'])->assertCreated();
    }
}
