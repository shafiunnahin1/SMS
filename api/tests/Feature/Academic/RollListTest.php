<?php

namespace Tests\Feature\Academic;

use App\Jobs\{SendPushJob, SendSmsJob};
use App\Models\{AcademicYear, Batch, Program, Student, User, YearStudent};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D307 AY.6: the new roll list as JSON / PDF for teachers and staff; publishing (only once every place has a roll) notifies each
// student and guardian in the app and sends one SMS per guardian phone (event roll_published; off sends none).
class RollListTest extends TestCase
{
    use RefreshDatabase;

    public function test_roll_list_pdf_and_publish(): void
    {
        Queue::fake();
        $this->travelTo('2026-11-10 10:00:00');
        $i = $this->makeInstitution('rlschool', 'school');
        $teacher = $this->makeUser($i, 'teacher');
        $host = $this->hostOf($i);
        $s = Tenancy::as($i, function () {
            $y27 = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31']);
            $seven = Program::create(['name' => '৭ম']);
            $a = Batch::create(['program_id' => $seven->id, 'name' => 'ক', 'academic_year_id' => $y27->id]);
            $kid = User::create(['name' => 'Rahim', 'phone' => '01700000001', 'password' => 'x', 'role' => 'student']);
            $mom = User::create(['name' => 'Mother', 'phone' => '01700000002', 'password' => 'x', 'role' => 'parent', 'institution_id' => Tenancy::current()->id]);
            $one = Student::create(['student_id' => 'S-1', 'user_id' => $kid->id, 'guardian_phone' => '01711111111']);
            $one->parents()->attach($mom->id, ['relationship' => 'mother', 'is_primary' => true, 'institution_id' => \App\Support\Tenancy::current()->id]);
            $two = Student::create(['student_id' => 'S-2', 'guardian_phone' => '01722222222']);
            $p1 = YearStudent::create(['academic_year_id' => $y27->id, 'program_id' => $seven->id, 'student_id' => $one->id, 'source' => 'promotion', 'admitted_at' => '2026-11-01', 'roll_no' => 1, 'batch_id' => $a->id]);
            $p2 = YearStudent::create(['academic_year_id' => $y27->id, 'program_id' => $seven->id, 'student_id' => $two->id, 'source' => 'admission', 'admitted_at' => '2026-11-02']);
            return compact('y27', 'seven', 'kid', 'mom', 'p2');
        });
        $url = "academic/years/{$s['y27']->id}/roll-list";
        $rows = $this->api('GET', $host, "$url?program_id={$s['seven']->id}", $teacher)->assertOk()->json('data');
        $this->assertSame([1, null], array_column($rows, 'roll_no'));
        $this->api('GET', $host, "$url?program_id={$s['seven']->id}", $this->makeUser($i, 'accountant'))->assertForbidden();
        $html = null;
        $this->mock(\App\Services\PdfService::class)->shouldReceive('render')->once()->andReturnUsing(function ($view, $data) use (&$html) {
            $html = view($view, $data + ['institution' => Tenancy::current(), 'theme' => ['primary_color' => '#000000'], 'locale' => 'bn', 'dir' => 'ltr', 'logo' => null])->render();
            return '%PDF-rolls';
        });
        $this->api('GET', $host, "$url?program_id={$s['seven']->id}&format=pdf", $teacher)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        foreach (['রোল তালিকা', '৭ম', '2027', 'Rahim', 'S-2', 'ক'] as $text) $this->assertStringContainsString($text, $html);

        // not before every place has a roll
        $this->api('POST', $host, "$url/publish", $teacher, ['program_id' => $s['seven']->id])->assertStatus(422)->assertJsonPath('error', 'roll_not_set');
        Tenancy::as($i, fn () => $s['p2']->update(['roll_no' => 2]));

        $this->api('POST', $host, "$url/publish", $teacher, ['program_id' => $s['seven']->id])->assertOk()
            ->assertJsonPath('data.students', 2)->assertJsonPath('data.notified', 2)->assertJsonPath('data.sms', 2);
        Queue::assertNotPushed(SendPushJob::class);   // D365 PUSH.1: no Firebase key here, and nobody has a phone
        $this->assertSame(1, $s['kid']->notifications()->where('data->type', 'roll_published')->count());
        $this->assertSame(1, $s['mom']->notifications()->where('data->type', 'roll_published')->count());
        Queue::assertPushed(SendSmsJob::class, fn ($j) => $j->eventKey === 'roll_published' && $j->phone === '01711111111');
        Queue::assertPushed(SendSmsJob::class, fn ($j) => $j->eventKey === 'roll_published' && $j->phone === '01722222222');

        // the SMS event switched off: the app still tells them, no SMS
        $i->forceFill(['settings' => array_replace($i->settings ?? [], ['sms_events' => ['roll_published' => 'off']])])->save();
        $this->api('POST', $host, "$url/publish", $teacher, ['program_id' => $s['seven']->id])->assertOk()->assertJsonPath('data.sms', 0)->assertJsonPath('data.notified', 2);

        // D365 PUSH.1: push on - the one with a phone gets one for the new row
        config(['services.fcm.project_id' => 'demo', 'services.fcm.credentials' => __FILE__]);
        $i->forceFill(['settings' => array_replace($i->settings ?? [], ['push' => ['enabled' => true]])])->save();
        $this->api('PUT', $host, 'push-device', $s['mom'], ['device_uuid' => '6f1c2d3e-4b5a-4c6d-8e7f-0a1b2c3d4e5f', 'platform' => 'android', 'app_version' => '1.1.0', 'push_token' => 'tok'])->assertOk();
        $this->api('POST', $host, "$url/publish", $teacher, ['program_id' => $s['seven']->id])->assertOk();
        Queue::assertPushed(SendPushJob::class, 1);
        Queue::assertPushed(SendPushJob::class, fn ($j) => $s['mom']->notifications()->whereKey($j->notificationId)->where('data->type', 'roll_published')->exists());
    }
}
