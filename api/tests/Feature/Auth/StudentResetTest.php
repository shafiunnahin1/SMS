<?php

namespace Tests\Feature\Auth;

use App\Models\{OtpToken, Student, User};
use App\Services\Auth\StudentResetService;
use App\Services\Sms\SmsGateway;
use App\Services\StudentService;
use App\Support\Tenancy;
use Illuminate\Support\Facades\Log;

// D381 (6) STPW.2: a student who forgot the password gets a code on the guardian's phone, with the student ID.
class StudentResetTest extends AuthTestCase
{
    private \ArrayObject $sms;

    private function world(?string $phone = '01711000001', string $slug = 'reseta'): array
    {
        $i = $this->makeInstitution($slug, 'school');
        $s = Tenancy::as($i, fn () => app(StudentService::class)->create(['name' => 'Rahim', 'guardian_phone' => $phone]));
        return [$this->hostOf($i), $s, User::findOrFail($s->user_id)];
    }

    private function listen(): void
    {
        $this->sms = new \ArrayObject();
        Log::listen(function ($e) { if (str_starts_with($e->message, '[dev sms]')) $this->sms[] = $e->message; });
    }

    private function forgot(string $h, string $login) { \Illuminate\Support\Facades\RateLimiter::clear(md5('login' . '127.0.0.1|' . $login)); return $this->api('POST', $h, 'auth/forgot-password', null, ['login' => $login]); }
    private function reset(string $h, string $login, string $code, string $pw = 'Golap77') { \Illuminate\Support\Facades\RateLimiter::clear(md5('login' . '127.0.0.1|' . $login)); return $this->api('POST', $h, 'auth/reset-password', null, ['login' => $login, 'token' => $code, 'password' => $pw, 'password_confirmation' => $pw]); }
    private function code(int $n = -1): string { $m = $this->sms[$n < 0 ? count($this->sms) + $n : $n]; preg_match('/: (\d{6}) \(/', $m, $x); return $x[1]; }

    public function test_the_code_goes_to_the_guardians_phone_and_sets_a_new_password_once(): void
    {
        [$h, $s, $u] = $this->world(); $this->listen();
        $u->createToken('phone');
        $this->forgot($h, $s->student_id)->assertOk();
        $this->assertCount(1, $this->sms);
        $this->assertStringContainsString('to 017******01', $this->sms[0]);
        $this->assertStringContainsString($s->student_id, $this->sms[0]);
        $row = OtpToken::where('user_id', $u->id)->sole();
        $this->assertStringNotContainsString('01711000001', json_encode($row->getAttributes()));
        $this->assertStringNotContainsString($this->code(), json_encode($row->getAttributes()));
        $this->assertEqualsWithDelta(300, now()->diffInSeconds($row->expires_at), 5);

        $code = $this->code();
        $this->reset($h, $s->student_id, $code, "x{$s->student_id}")->assertStatus(422)->assertJsonValidationErrors(['password']);   // never the ID; the code stays
        $this->reset($h, $s->student_id, $code)->assertOk();
        $u->refresh();
        $this->assertSame([null, 0], [$u->issued_password, $u->tokens()->count()]);
        $this->login($h, $s->student_id, 'Golap77')->assertOk();
        $this->reset($h, $s->student_id, $code, 'Golap78')->assertStatus(422)->assertJson(['error' => 'invalid_token']);
    }

    public function test_the_answer_is_the_same_for_everyone(): void
    {
        [$h, $s, $u] = $this->world(null); $this->listen();
        [, $far] = $this->world('01711000002', 'resetb');
        $known = $this->forgot($h, $s->student_id)->assertOk()->getContent();            // no guardian's phone
        $this->assertSame($known, $this->forgot($h, '99999999')->assertOk()->getContent());   // no such ID
        $this->assertSame(0, count($this->sms));
        Tenancy::as($u->institution, fn () => Student::whereKey($s->id)->update(['guardian_phone' => '01711000009']));
        $this->assertSame($known, $this->forgot($h, $s->student_id)->assertOk()->getContent());
        $this->assertCount(1, $this->sms);
        $u->forceFill(['is_active' => false])->saveQuietly();
        $this->assertSame($known, $this->forgot($h, $s->student_id)->assertOk()->getContent());
        $this->assertCount(1, $this->sms);
        $this->assertNotNull($far);
        $this->assertSame($this->reset($h, '99999999', '123456')->assertStatus(422)->getContent(), $this->reset($h, $s->student_id, '123456')->assertStatus(422)->getContent());
    }

    public function test_five_wrong_tries_end_a_code_and_it_is_old_after_five_minutes(): void
    {
        [$h, $s] = $this->world(); $this->listen();
        $this->forgot($h, $s->student_id);
        $code = $this->code(); $wrong = $code === '111111' ? '222222' : '111111';
        for ($i = 0; $i < 5; $i++) $this->reset($h, $s->student_id, $wrong)->assertStatus(422);
        $this->reset($h, $s->student_id, $code)->assertStatus(422);
        $this->forgot($h, $s->student_id);
        for ($i = 0; $i < 4; $i++) $this->reset($h, $s->student_id, $this->code() === '111111' ? '222222' : '111111')->assertStatus(422);
        $this->travel(6)->minutes();
        $this->reset($h, $s->student_id, $this->code())->assertStatus(422);
        $this->forgot($h, $s->student_id);
        $this->reset($h, $s->student_id, $this->code())->assertOk();
    }

    public function test_at_most_five_codes_a_day_for_one_student(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(10));
        [$h, $s] = $this->world(); $this->listen();
        for ($i = 0; $i < 7; $i++) $this->forgot($h, $s->student_id)->assertOk();
        $this->assertCount(StudentResetService::DAILY, $this->sms);
        $this->reset($h, $s->student_id, $this->code(0))->assertStatus(422);   // a newer code ends the older one
        $this->travel(1)->days();
        $this->forgot($h, $s->student_id)->assertOk();
        $this->assertCount(StudentResetService::DAILY + 1, $this->sms);
    }

    public function test_a_gateway_that_refuses_changes_neither_the_answer_nor_leaves_a_code(): void
    {
        [$h, $s, $u] = $this->world();
        config(['services.sms.driver' => 'bulksmsbd']);
        $this->mock(SmsGateway::class)->shouldReceive('send')->once()->andReturnFalse();
        $this->assertSame($this->forgot($h, '99999999')->getContent(), $this->forgot($h, $s->student_id)->assertOk()->getContent());
        $this->assertNotNull(OtpToken::where('user_id', $u->id)->sole()->used_at);
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('sms_logs')->count());   // nothing on the institution's account
    }

    public function test_an_own_email_or_a_guardians_account_works_as_before(): void
    {
        [$h, , $u] = $this->world(); $this->listen();
        $u->forceFill(['email' => 'rahim@example.test'])->saveQuietly();
        $this->forgot($h, 'rahim@example.test')->assertOk();
        $this->assertCount(1, $this->sentMails());
        $this->assertCount(0, $this->sms);
        $this->user($u->institution, 'parent', ['phone' => '01811000001']);
        $this->forgot($h, '01811000001')->assertOk();
        $this->assertCount(1, $this->sms);
    }
}
