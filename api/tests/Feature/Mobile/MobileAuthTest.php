<?php

namespace Tests\Feature\Mobile;

use App\Models\MobileDevice;
use App\Services\Auth\TokenService;
use App\Support\Tenancy;
use Laravel\Sanctum\PersonalAccessToken;

// D273 RM.1 (mobile-app.md sections 1, 2a, 3, 16): sign-in on the institution's host, one token per phone, the token's own rules
class MobileAuthTest extends MobileTestCase
{
    public function test_login_on_the_institution_host_gives_a_bearer_token_and_registers_the_phone(): void
    {
        $i = $this->makeInstitution('dhanmondi');
        $teacher = $this->user($i, 'teacher', ['email' => 't@d.test']);

        $res = $this->mobileLogin($this->hostOf($i), 't@d.test')->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer')->assertJsonPath('data.user.id', $teacher->id);
        $this->assertNotEmpty($res->json('data.token'));
        $this->assertStringNotContainsString('push_token', $res->getContent());

        $device = Tenancy::as($i, fn () => MobileDevice::sole());
        $this->assertSame($res->json('data.mobile_device_id'), $device->id);
        $this->assertEquals([$teacher->id, self::UUID_A, 'android', '1.0.0'], [$device->user_id, $device->device_uuid, $device->platform, $device->app_version]);
        $this->assertSame('mobile:' . self::UUID_A, PersonalAccessToken::sole()->name);
        $this->assertNull(PersonalAccessToken::sole()->expires_at, 'no absolute lifetime: the 90-day idle rule decides');
    }

    public function test_a_new_login_on_the_same_phone_replaces_its_token_and_keeps_one_row(): void
    {
        $i = $this->makeInstitution('dhanmondi');
        $this->user($i, 'teacher', ['email' => 't@d.test']);
        $first = $this->phoneToken($i, 't@d.test');
        $second = $this->phoneToken($i, 't@d.test');

        $this->assertSame(1, Tenancy::as($i, fn () => MobileDevice::count()));
        $this->mobile('GET', $this->hostOf($i), 'devices', $first)->assertUnauthorized();
        $this->mobile('GET', $this->hostOf($i), 'devices', $second)->assertOk();
    }

    public function test_wrong_password_and_unknown_user_get_the_same_answer_and_no_phone_row(): void
    {
        $i = $this->makeInstitution('dhanmondi');
        $this->user($i, 'teacher', ['email' => 't@d.test']);
        $wrong = $this->mobileLogin($this->hostOf($i), 't@d.test', self::UUID_A, 'Wrong-pass-26')->assertUnauthorized();
        $unknown = $this->mobileLogin($this->hostOf($i), 'nobody@d.test')->assertUnauthorized();
        $this->assertSame($wrong->json(), $unknown->json());
        $this->assertSame('invalid_credentials', $wrong->json('error'));
        $this->assertSame(0, Tenancy::as($i, fn () => MobileDevice::count()));
    }

    public function test_the_mobile_api_is_not_on_the_central_host_or_an_unknown_host(): void
    {
        $this->user(null, 'super_admin', ['email' => 'sa@x.test']);
        $this->mobileLogin(self::CENTRAL, 'sa@x.test')->assertNotFound();
        $this->mobileLogin('nobody.' . config('tenancy.base_domain'), 'sa@x.test')->assertNotFound()->assertJsonPath('error', 'institution_not_found');
        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_login_requires_the_phone_fields(): void
    {
        $i = $this->makeInstitution('dhanmondi');
        $this->user($i, 'teacher', ['email' => 't@d.test']);
        $this->mobile('POST', $this->hostOf($i), 'auth/login', null, ['login' => 't@d.test', 'password' => self::PASSWORD])
            ->assertUnprocessable()->assertJsonValidationErrors(['device_uuid', 'app_version']);
        $this->mobile('POST', $this->hostOf($i), 'auth/login', null,
            ['login' => 't@d.test', 'password' => self::PASSWORD, 'device_uuid' => 'not-a-uuid', 'app_version' => '1.0.0', 'platform' => 'windows'])
            ->assertUnprocessable()->assertJsonValidationErrors(['device_uuid', 'platform']);
    }

    public function test_a_two_factor_account_gets_no_phone_token(): void
    {
        $i = $this->makeInstitution('dhanmondi');
        $this->user($i, 'admin', ['email' => 'a@d.test', 'two_factor_enabled' => true]);
        $this->mobileLogin($this->hostOf($i), 'a@d.test')->assertForbidden()->assertJsonPath('error', 'two_factor_web_only');
        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_a_phone_token_opens_only_the_mobile_api_and_a_web_token_never_opens_it(): void
    {
        $i = $this->makeInstitution('dhanmondi');
        $teacher = $this->user($i, 'teacher', ['email' => 't@d.test']);
        $host = $this->hostOf($i);
        $phone = $this->phoneToken($i, 't@d.test');

        $this->callWithToken('GET', $host, 'auth/me', $phone)->assertUnauthorized();
        $web = app(TokenService::class)->issue($teacher, request());
        $this->callWithToken('GET', $host, 'auth/me', $web)->assertOk();
        $this->mobile('GET', $host, 'devices', $web)->assertUnauthorized();
        $this->mobile('GET', $host, 'devices', $phone)->assertOk();
    }

    public function test_a_phone_token_ends_after_90_days_without_use_and_every_use_renews_it(): void
    {
        $i = $this->makeInstitution('dhanmondi');
        $this->user($i, 'parent', ['email' => 'p@d.test']);
        $this->user($i, 'teacher', ['email' => 't@d.test']);
        $host = $this->hostOf($i);
        $used = $this->phoneToken($i, 'p@d.test', self::UUID_A);
        $idle = $this->phoneToken($i, 't@d.test', self::UUID_B);

        $this->travel(80)->days();
        $this->mobile('GET', $host, 'devices', $used)->assertOk();      // renewed at day 80
        $this->travel(80)->days();                                        // day 160: 80 days since the last use
        $this->mobile('GET', $host, 'devices', $used)->assertOk();
        $this->mobile('GET', $host, 'devices', $idle)->assertUnauthorized()->assertJsonPath('error', 'unauthenticated');   // 160 days idle
    }

    public function test_web_sign_ins_never_push_out_a_phone_token(): void
    {
        $i = $this->makeInstitution('dhanmondi');
        $teacher = $this->user($i, 'teacher', ['email' => 't@d.test']);
        $phone = $this->phoneToken($i, 't@d.test');
        for ($n = 0; $n < config('auth_policy.max_tokens_per_user') + 2; $n++) app(TokenService::class)->issue($teacher, request());

        $this->mobile('GET', $this->hostOf($i), 'devices', $phone)->assertOk();
        $this->assertSame(config('auth_policy.max_tokens_per_user'), $teacher->tokens()->where('name', 'web')->count());
    }

    public function test_a_phone_token_does_not_work_on_another_institutions_host(): void
    {
        $a = $this->makeInstitution('dhanmondi');
        $b = $this->makeInstitution('mirpur');
        $this->user($a, 'teacher', ['email' => 't@d.test']);
        $phone = $this->phoneToken($a, 't@d.test');
        $res = $this->mobile('GET', $this->hostOf($b), 'devices', $phone);
        $this->assertContains($res->status(), [401, 403]);
        $this->assertStringNotContainsString(self::UUID_A, $res->getContent());
    }

    public function test_logout_ends_the_token_and_forgets_the_push_token_but_keeps_the_phone(): void
    {
        $i = $this->makeInstitution('dhanmondi');
        $this->user($i, 'teacher', ['email' => 't@d.test']);
        $host = $this->hostOf($i);
        $phone = $this->phoneToken($i, 't@d.test');
        $this->mobile('PUT', $host, 'devices/current/push-token', $phone, ['push_token' => 'fcm-registration-token'])->assertOk();

        $this->mobile('POST', $host, 'auth/logout', $phone)->assertOk();
        $this->mobile('GET', $host, 'devices', $phone)->assertUnauthorized();
        $device = Tenancy::as($i, fn () => MobileDevice::sole());
        $this->assertNull($device->push_token);
        $this->assertNull($device->revoked_at);
        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_a_locked_or_deactivated_user_loses_the_phone_token(): void
    {
        $i = $this->makeInstitution('dhanmondi');
        $teacher = $this->user($i, 'teacher', ['email' => 't@d.test']);
        $phone = $this->phoneToken($i, 't@d.test');
        $teacher->forceFill(['is_active' => false])->save();
        $this->mobile('GET', $this->hostOf($i), 'devices', $phone)->assertUnauthorized();
    }
}
