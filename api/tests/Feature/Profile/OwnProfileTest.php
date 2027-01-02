<?php

namespace Tests\Feature\Profile;

use App\Exceptions\BusinessException;
use App\Models\{AuditLog, OtpToken, Teacher, User};
use App\Services\SmsService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D287 (3) / D292 PRF.1: teachers, staff and the admin edit their own photo, address, qualification and bio at once; a new
// phone or email saves only after the OTP sent to the NEW address (SMS on the institution's credit); admin-only fields
// (designation, salary, joining date, employee ID) are refused; a teacher picks the optional public fields; audit holds names only.
class OwnProfileTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_a_teacher_edits_own_fields_and_public_choices_but_never_admin_fields(): void
    {
        $s = $this->school('prf'); $h = $s['host']; $t = $s['karimUser'];
        $this->api('PUT', $h, 'profile', $t, ['address' => 'Road 7, Dhaka', 'bio' => 'Teaches maths', 'qualification' => 'MSc',
            'public_fields' => ['bio', 'phone']])->assertOk()
            ->assertJsonPath('data.address', 'Road 7, Dhaka')->assertJsonPath('data.qualification', 'MSc')
            ->assertJsonPath('data.public.fields', ['bio', 'phone']);
        Tenancy::as($s['i'], function () use ($t) {
            $teacher = Teacher::where('user_id', $t->id)->first();
            $this->assertSame('MSc', $teacher->qualification, "a teacher's qualification stays on teachers (D292 (1))");
            $this->assertSame(['bio', 'phone'], $teacher->public_fields);
            $this->assertNull(User::find($t->id)->qualification);
            $log = AuditLog::where('action', 'profile.updated')->latest('id')->first();
            $this->assertEqualsCanonicalizing(['address', 'bio', 'qualification', 'public_fields'], $log->new_data['fields'] ?? []);
            $this->assertStringNotContainsString('Road 7', json_encode($log->toArray()), 'no values in the audit log');
        });
        foreach (['designation' => 'Head', 'salary' => '90000', 'joining_date' => '2020-01-01', 'employee_id' => 'X', 'phone' => '01711999999', 'name' => 'Z'] as $k => $v) {
            $this->api('PUT', $h, 'profile', $t, [$k => $v])->assertForbidden();
        }
        $this->api('PUT', $h, 'profile', $t, ['public_fields' => ['address']])->assertStatus(422);   // the address is never public
        $this->api('GET', $h, 'profile', $t)->assertOk()->assertJsonPath('data.employee_id', 'T-K')->assertJsonPath('data.bio', 'Teaches maths');
    }

    public function test_the_admin_keeps_qualification_on_users_and_has_no_public_choices(): void
    {
        $s = $this->school('prf2'); $h = $s['host']; $a = $s['admin'];
        $this->api('PUT', $h, 'profile', $a, ['qualification' => 'MA', 'address' => 'Khulna'])->assertOk()->assertJsonPath('data.public', null);
        $this->assertSame('MA', User::find($a->id)->qualification);
        $this->api('PUT', $h, 'profile', $a, ['public_fields' => ['bio']])->assertForbidden();
        $this->api('GET', $h, 'profile', $s['parent'])->assertForbidden();
        // a staff member (D88 identity) reaches their own profile without any department duty
        $staff = $this->makeUser($s['i'], 'institution_staff');
        $this->api('PUT', $h, 'profile', $staff, ['address' => 'Rajshahi', 'qualification' => 'BCom'])->assertOk()->assertJsonPath('data.address', 'Rajshahi');
        $this->assertSame('BCom', User::find($staff->id)->qualification);
        $this->api('PUT', $h, 'profile', $staff, ['designation' => 'Head clerk'])->assertForbidden();
    }

    public function test_a_new_phone_needs_the_otp_sent_to_it_and_the_old_phone_gets_a_notice(): void
    {
        $s = $this->school('prf3'); $h = $s['host']; $t = $s['karimUser'];
        $t->forceFill(['phone' => '01711000111'])->save();
        $sent = [];
        $this->mock(SmsService::class)->shouldReceive('send')->andReturnUsing(function ($to, $text) use (&$sent) { $sent[] = [$to, $text]; return true; });

        $this->api('POST', $h, 'profile/contact', $t, ['kind' => 'phone', 'value' => '01811000222'])->assertOk()->assertJsonPath('data.sent_to', '018******22');
        $this->assertSame('01811000222', $sent[0][0], 'the code goes to the NEW phone');
        preg_match('/\b(\d{4,8})\b/', $sent[0][1], $m);
        $this->assertSame('01711000111', User::find($t->id)->phone, 'nothing changes before the code');

        $this->api('POST', $h, 'profile/contact/verify', $t, ['otp' => '000000x'])->assertStatus(422)->assertJsonPath('error', 'invalid_otp');
        $this->api('POST', $h, 'profile/contact/verify', $t, ['otp' => $m[1]])->assertOk()->assertJsonPath('data.signed_out', true);
        $this->assertSame('01811000222', User::find($t->id)->phone);
        $this->assertSame('01711000111', $sent[1][0], 'the old phone only gets a notice');
        $this->assertStringNotContainsString($m[1], $sent[1][1]);
        $this->assertSame(0, User::find($t->id)->tokens()->count(), 'a changed login phone signs the user out everywhere (UserObserver)');
        $this->api('POST', $h, 'profile/contact/verify', $t, ['otp' => $m[1]])->assertStatus(422);   // the code works once
        Tenancy::as($s['i'], fn () => $this->assertSame(1, AuditLog::where('action', 'profile.contact_changed')->count()));
    }

    public function test_no_sms_credit_means_no_phone_change_and_a_taken_phone_is_refused(): void
    {
        $s = $this->school('prf4'); $h = $s['host']; $t = $s['karimUser'];
        $this->mock(SmsService::class)->shouldReceive('send')->andThrow(new BusinessException('SMS wallet balance too low', 'sms_quota_exceeded', 402));
        $this->api('POST', $h, 'profile/contact', $t, ['kind' => 'phone', 'value' => '01811000333'])->assertStatus(402);
        $this->assertSame(0, OtpToken::where('user_id', $t->id)->whereNull('used_at')->count(), 'an unsent code never stays usable');

        $s['otherUser']->forceFill(['phone' => '01811000444'])->save();
        $this->api('POST', $h, 'profile/contact', $t, ['kind' => 'phone', 'value' => '01811000444'])->assertStatus(422)->assertJsonPath('error', 'contact_taken');
        $this->api('POST', $h, 'profile/contact', $t, ['kind' => 'email', 'value' => 'not-an-email'])->assertStatus(422);
    }
}
