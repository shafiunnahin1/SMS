<?php

namespace Tests\Feature\Calendar;

use App\Jobs\SendAlarmsJob;
use App\Models\{AuditLog, Batch, Holiday, LeaveApplication, LeaveType, MobileDevice, PageGuide, Program, StudentLeaveRequest, User};
use App\Services\Calendar\Alarms;
use App\Services\Push\FcmClient;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, Queue};
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D386 (4) WAKE.1: the moments the phone rings, who may change what, and the silent list to the app
class AlarmTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    private array $s;
    /** [token, data] of every silent message; token => FcmClient's answer */
    private array $sent = [];
    private array $answers = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-14 12:00:00');   // a Monday, noon in Dhaka (the app's zone)
        Cache::flush();
        $this->mock(FcmClient::class, function ($m) {
            $m->shouldReceive('configured')->andReturn(true);
            $m->shouldReceive('web')->andReturn(null);
            $m->shouldReceive('silent')->andReturnUsing(function ($token, $data, $collapse) { $this->sent[] = [$token, $data, $collapse]; return $this->answers[$token] ?? FcmClient::SENT; });
        });
        $this->s = $this->school('alm');
        $this->settings(['hr' => ['weekly_holidays' => [5]], 'presence' => ['teacher_start' => '08:00', 'staff_start' => '07:30'], 'hours' => ['regular' => ['student_start' => '09:00'], 'special' => []]]);
    }

    private function settings(array $more): void
    {
        $i = $this->s['i']->fresh();
        Tenancy::as($i, fn () => $i->forceFill(['settings' => array_replace($i->settings ?? [], $more)])->save());
    }

    private function mine(User $u): array { return $this->api('GET', $this->s['host'], 'alarm', $u->fresh())->assertOk()->json('data'); }

    /** 'd H:i' of each alarm */
    private function at(User $u): array { return array_map(fn ($x) => substr($x, 8, 2) . ' ' . substr($x, 11, 5), $this->mine($u)['times']); }

    private function phone(User $u, string $token, array $more = []): MobileDevice
    {
        return Tenancy::as($this->s['i']->fresh(), fn () => tap((new MobileDevice)->forceFill($more + ['institution_id' => $u->institution_id, 'user_id' => $u->id, 'device_uuid' => fake()->uuid(),
            'platform' => 'android', 'app_version' => '1.2.0', 'push_token' => $token]))->save());
    }

    private function work(SendAlarmsJob $job): void { Tenancy::as($this->s['i']->fresh(), fn () => $job->handle(app(Alarms::class), app(FcmClient::class))); }

    public function test_when_the_phone_rings(): void
    {
        $teacher = $this->s['karimUser'];
        $d = $this->mine($teacher);
        $this->assertSame('2026-12-15T07:30:00+06:00', $d['times'][0], 'the start of today is over');
        $this->assertSame([true, true, true, 30, null], [$d['institution_on'], $d['applies'], $d['on'], $d['minutes'], $d['missing']]);
        $days = ['15', '16', '17', '19', '20', '21', '22', '23', '24', '26', '27'];   // 18 and 25 are Fridays
        $this->assertSame(array_map(fn ($x) => "{$x} 07:30", $days), $this->at($teacher));
        $this->assertSame('15 07:00', $this->at($this->s['admin'])[0], 'without a record: the hours of the staff');
        $this->assertSame('15 08:30', $this->at($this->s['mine']->user)[0]);

        // a holiday, special hours, the own approved leave (a waiting one does not count)
        $i = $this->s['i']->fresh();
        Tenancy::as($i, function () use ($teacher) {
            Holiday::create(['title' => 'Victory day', 'date' => '2026-12-16', 'type' => 'public']);
            $type = LeaveType::create(['name' => 'Casual', 'days_per_year' => 10, 'is_paid' => true]);
            foreach ([['2026-12-19', '2026-12-20', 'approved'], ['2026-12-21', '2026-12-21', 'pending']] as [$from, $to, $status]) {
                LeaveApplication::create(['user_id' => $teacher->id, 'leave_type_id' => $type->id, 'from_date' => $from, 'to_date' => $to, 'total_days' => 1, 'status' => $status]);
            }
        });
        $this->settings(['hours' => ['regular' => ['student_start' => '09:00'], 'special' => [['name' => 'Winter', 'from' => '2026-12-24', 'to' => '2027-01-10', 'teacher_start' => '09:00']]]]);
        $this->assertSame(['15 07:30', '17 07:30', '21 07:30', '22 07:30', '23 07:30', '24 08:30', '26 08:30', '27 08:30'], $this->at($teacher));

        // the own choice
        $this->api('PUT', $this->s['host'], 'alarm', $teacher, ['minutes' => 4])->assertStatus(422);
        $this->api('PUT', $this->s['host'], 'alarm', $teacher, [])->assertStatus(422);
        $teacher->forceFill(['notification_preferences' => ['push' => false]])->save();
        $this->assertSame('2026-12-15T07:00:00+06:00', $this->api('PUT', $this->s['host'], 'alarm', $teacher, ['minutes' => 60])->assertOk()->json('data.times.0'));
        $this->assertSame([], $this->api('PUT', $this->s['host'], 'alarm', $teacher, ['on' => false])->assertOk()->json('data.times'));
        $this->assertEquals(['push' => false, 'alarm' => ['on' => false, 'minutes' => 60]], $teacher->fresh()->notification_preferences);
    }

    public function test_a_guardian_is_rung_once_for_each_different_time(): void
    {
        $parent = $this->s['parent'];
        $this->assertCount(11, $this->at($parent), 'two children in the same class: once');
        $i = $this->s['i']->fresh();
        $play = Tenancy::as($i, function () {
            $p = Program::create(['name' => 'Play']);
            $b = Batch::create(['program_id' => $p->id, 'name' => 'A']);
            $this->s['sister']->enrollments()->update(['program_id' => $p->id, 'batch_id' => $b->id]);
            StudentLeaveRequest::create(['student_id' => $this->s['mine']->id, 'from_date' => '2026-12-16', 'to_date' => '2026-12-16', 'total_days' => 1, 'reason' => 'x', 'status' => 'approved']);
            return $p->id;
        });
        $this->settings(['hours' => ['regular' => ['student_start' => '09:00', 'programs' => [$play => ['start' => '10:00', 'end' => null]]], 'special' => []]]);
        $this->assertSame(['15 08:30', '15 09:30', '16 09:30', '17 08:30', '17 09:30'], array_slice($this->at($parent), 0, 5));
        $this->assertSame(['15 08:30', '17 08:30'], array_slice($this->at($this->s['mine']->user), 0, 2));
    }

    public function test_what_is_not_set_and_the_institutions_switch(): void
    {
        $teacher = $this->s['karimUser'];
        $this->settings(['hr' => []]);
        $this->assertSame(['weekly', []], [$this->mine($teacher)['missing'], $this->mine($teacher)['times']]);
        $this->assertFalse($this->api('GET', $this->s['host'], 'admin/settings/alarm', $this->s['admin'])->assertOk()->json('data.weekly_set'));
        $this->settings(['hr' => ['weekly_holidays' => []], 'hours' => []]);
        $this->assertCount(13, $this->at($teacher), 'no weekly holiday, chosen so');
        $this->assertSame('hours', $this->mine($this->s['mine']->user)['missing']);

        $this->api('PUT', $this->s['host'], 'admin/settings/alarm', $teacher, ['enabled' => false])->assertForbidden();
        foreach ([1, 2] as $_) $this->api('PUT', $this->s['host'], 'admin/settings/alarm', $this->s['admin'], ['enabled' => false])->assertOk()->assertJsonPath('data.enabled', false);
        $this->assertSame(1, Tenancy::as($this->s['i'], fn () => AuditLog::where('action', 'alarm.settings')->count()));
        $this->assertSame([false, []], [$this->mine($teacher)['institution_on'], $this->mine($teacher)['times']]);
    }

    public function test_the_app_gets_a_silent_list_when_something_changes(): void
    {
        $i = $this->s['i']->fresh();
        $teacher = $this->s['karimUser'];
        Tenancy::as($i, fn () => Holiday::create(['title' => 'A', 'date' => '2026-12-16', 'type' => 'public']));
        Queue::assertNotPushed(SendAlarmsJob::class);   // nobody has a phone for it
        $this->phone($teacher, 'tok-t');
        $this->phone($teacher, 'tok-old', ['app_version' => '1.1.0']);
        $this->phone($teacher, 'tok-gone', ['revoked_at' => now()]);
        $this->phone($this->s['parent'], 'tok-p');
        $jobs = fn () => Queue::pushed(SendAlarmsJob::class)->values();

        Tenancy::as($i, function () { foreach (['2026-12-20', '2026-12-21'] as $day) Holiday::create(['title' => 'B', 'date' => $day, 'type' => 'public']); });
        $this->assertCount(1, $jobs(), 'several changes in a row are one list');
        $this->work($jobs()[0]);
        $this->assertSame(['tok-t', 'tok-p'], collect($this->sent)->sortBy(fn ($x) => $x[0] === 'tok-p')->pluck(0)->all());
        [, $data, $collapse] = collect($this->sent)->firstWhere(0, 'tok-t');
        $this->assertSame(['type', 'at'], array_keys($data));
        $this->assertSame(['alarms', $this->mine($teacher)['times']], [$data['type'], json_decode($data['at'], true)]);
        $this->assertSame('alarms', $collapse);

        // the start time and the switch: everybody; a leave and the own choice: that person; another setting: nobody
        $this->settings(['presence' => ['teacher_start' => '08:15', 'staff_start' => '07:30']]);
        $this->assertCount(2, $jobs());
        $this->settings(['push' => ['enabled' => false]]);
        $this->assertCount(2, $jobs());
        $this->api('PUT', $this->s['host'], 'alarm', $teacher, ['on' => false])->assertOk();
        $this->assertSame([$teacher->id], $jobs()[2]->userIds);
        $this->sent = [];
        $this->work($jobs()[2]);
        $this->assertSame([['tok-t', ['type' => 'alarms', 'at' => '[]'], 'alarms']], $this->sent, 'off: an empty list stops the alarm');
        $leave = Tenancy::as($i, fn () => StudentLeaveRequest::create(['student_id' => $this->s['mine']->id, 'from_date' => '2026-12-16', 'to_date' => '2026-12-16', 'total_days' => 1, 'reason' => 'x', 'status' => 'pending']));
        $this->assertCount(3, $jobs());
        Tenancy::as($i, fn () => $leave->forceFill(['status' => 'approved'])->save());
        $this->assertEqualsCanonicalizing([$this->s['mine']->user_id, $this->s['parent']->id], $jobs()[3]->userIds);

        // Google busy: that phone again; a dead token is forgotten
        $this->answers = ['tok-t' => FcmClient::RETRY, 'tok-p' => FcmClient::GONE];
        $this->work(new SendAlarmsJob($i->id));
        $this->assertSame([2, [Tenancy::as($i, fn () => MobileDevice::where('push_token', 'tok-t')->value('id'))]], [$jobs()[4]->try, $jobs()[4]->deviceIds]);
        $this->assertSame(0, Tenancy::as($i, fn () => MobileDevice::where('push_token', 'tok-p')->count()));

        // once a week for everybody
        Cache::flush();
        $this->artisan('alarms:send')->assertSuccessful();
        $this->assertCount(6, $jobs());
        $this->assertNull($jobs()[5]->userIds);
    }

    // IPS Live is the app of one school; the other institutions get the same system under other names
    public function test_no_text_of_the_system_names_the_app_of_one_school(): void
    {
        $files = [...glob(lang_path('*/*.php')), database_path('seeders/data/page-guides.json'), ...glob(base_path('../frontend/src/i18n/*.json'))];
        $this->assertGreaterThan(10, count($files));
        foreach ($files as $f) $this->assertStringNotContainsStringIgnoringCase('IPS Live', file_get_contents($f), basename(dirname($f)) . '/' . basename($f));
    }

    public function test_the_guide_on_the_live_site_gets_the_new_line_once(): void
    {
        PageGuide::whereIn('page_key', ['admin/settings/sms', 'admin/settings/presence'])->delete();
        PageGuide::create(['page_key' => 'admin/settings/presence', 'version' => 1, 'updated_by' => null, 'title_bn' => 'ক', 'title_en' => 'A', 'steps_bn' => 'স্কুলে বসে IPS Live অ্যাপে', 'steps_en' => 'open this page in the IPS Live app, press', 'mistakes_bn' => 'খ', 'mistakes_en' => 'B']);
        PageGuide::create(['page_key' => 'admin/settings/sms', 'version' => 1, 'updated_by' => null, 'title_bn' => 'ক', 'title_en' => 'A', 'steps_bn' => "১\n২", 'steps_en' => "1\n2", 'mistakes_bn' => 'খ', 'mistakes_en' => 'B']);
        $m = require database_path('migrations/2027_02_09_000001_update_the_sms_settings_page_guide.php');
        $m->up();
        $m->up();
        $g = PageGuide::where('page_key', 'admin/settings/sms')->sole();
        $lines = explode("\n", $g->steps_en);
        $this->assertSame([2, 3, '1', '2'], [$g->version, count($lines), $lines[0], $lines[2]]);
        $this->assertStringStartsWith('Under "Morning alarm"', $lines[1]);
        $this->assertSame([2, "open this page in your institution's app, press"], [PageGuide::where('page_key', 'admin/settings/presence')->value('version'), PageGuide::where('page_key', 'admin/settings/presence')->value('steps_en')]);
    }
}
