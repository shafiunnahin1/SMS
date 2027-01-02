<?php

namespace Tests\Feature\Auth;

use App\Models\{Institution, MobileDevice, StaffMember, Teacher, User};
use App\Services\Auth\{LastingLogin, TokenService};
use App\Services\Presence\{PresenceBrowser, PresencePhones};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

// D383 (7) WIFI.4: a registered phone with the institution's app and the approved attendance browser stay signed in; all others keep D26 / D51
class LastingLoginTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '6f1c2d3e-4b5a-4c6d-8e7f-0a1b2c3d4e5f';

    private Institution $i;
    private string $host;
    private User $admin;
    /** the cookies of the one browser in use: name => value */
    private array $jar = [];
    private string $files;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        // a store that lets a session end by its age, as on live (the `array` one forgets everything between two browsers)
        $this->files = sys_get_temp_dir() . '/stay-' . bin2hex(random_bytes(6));
        mkdir($this->files);
        config(['session.driver' => 'file', 'session.files' => $this->files]);
        $this->i = $this->makeInstitution('stay-x', 'school');
        $this->i->forceFill(['settings' => ['hr' => ['weekly_holidays' => [5]], 'presence' => ['mode' => 'on', 'teacher_start' => '09:00', 'browser' => true]]])->save();
        $this->host = $this->hostOf($this->i);
        $this->admin = $this->makeUser($this->i, 'admin');
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->files . '/*'));
        rmdir($this->files);
        parent::tearDown();
    }

    private function web(string $method, string $path, array $data = [], ?string $host = null): TestResponse
    {
        $host ??= $this->host;
        $this->app['auth']->forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app['cookie']->flushQueuedCookies();       // one process serves all requests here, on live each has its own
        $this->defaultCookies = $this->unencryptedCookies = [];
        $this->withHeaders(['Referer' => "http://{$host}/", 'Accept' => 'application/json'])->withCredentials();
        foreach ($this->jar as $k => $v) $this->withCookie($k, $v);
        $res = $this->json($method, "http://{$host}/api/v1/{$path}", $data);
        foreach ([config('session.cookie'), LastingLogin::COOKIE, PresenceBrowser::COOKIE] as $k) {
            if (!$c = $res->getCookie($k)) continue;
            if ($c->getExpiresTime() && $c->getExpiresTime() < now()->timestamp) unset($this->jar[$k]);
            else $this->jar[$k] = $c->getValue();
        }
        foreach (glob($this->files . '/*') as $f) if (abs(filemtime($f) - time()) < 60) touch($f, now()->timestamp);   // written just now, by the test's clock
        clearstatcache();
        $this->flushHeaders();
        return $res;
    }

    private function login(User $u, string $password = 'Secret@1234'): void
    {
        $this->travel(1)->minutes();   // the sign-in limit per minute
        $this->web('POST', 'auth/login', ['login' => $u->email, 'password' => $password])->assertOk();
    }

    private function phone(string $version = '1.2.0', string $uuid = self::PHONE): TestResponse
    {
        return $this->web('PUT', 'push-device', ['device_uuid' => $uuid, 'platform' => 'android', 'app_version' => $version, 'push_token' => null]);
    }

    /** the browser drops what is over, as a real one does: the session's cookie after 7 days */
    private function later(int $days): void
    {
        $this->travel($days)->days();
        if ($days >= 7) unset($this->jar[config('session.cookie')]);
    }

    private function row(string $uuid = self::PHONE): MobileDevice { return Tenancy::as($this->i, fn () => MobileDevice::where('device_uuid', $uuid)->firstOrFail()); }

    private function teacher(): User
    {
        $u = $this->makeUser($this->i, 'teacher');
        Tenancy::as($this->i, fn () => Teacher::create(['user_id' => $u->id, 'employee_id' => 'T-1']));
        return $u;
    }

    public function test_a_phone_not_opened_for_eight_days_or_a_year_is_still_signed_in(): void
    {
        foreach (['admin', 'accountant', 'institution_staff', 'teacher', 'student', 'parent'] as $role) {
            $this->travelBack();
            $this->jar = [];
            $u = $role === 'admin' ? $this->admin : $this->makeUser($this->i, $role);
            $this->login($u);
            $this->assertArrayNotHasKey(LastingLogin::COOKIE, $this->jar);
            $c = $this->phone()->assertOk()->getCookie(LastingLogin::COOKIE);
            $this->assertSame([true, 'lax', null, '/api'], [$c->isHttpOnly(), $c->getSameSite(), $c->getDomain(), $c->getPath()], $role);
            $this->assertEqualsWithDelta(now()->addDays(400)->timestamp, $c->getExpiresTime(), 5);
            $this->later(8);
            $this->web('GET', 'auth/me')->assertOk()->assertJsonPath('data.user.id', $u->id);
            $this->assertArrayHasKey(config('session.cookie'), $this->jar);
            $this->later(2);                              // the session is there, the role's limits are long over
            $this->web('GET', 'notifications')->assertOk();
            $this->later(390);
            $this->web('GET', 'auth/me')->assertOk();     // each opening gives the cookie another 400 days
            $this->later(390);
            $this->web('GET', 'auth/me')->assertOk();
            $this->assertSame(1, $u->tokens()->count(), $role);
        }
        $this->later(401);
        $this->web('GET', 'auth/me')->assertUnauthorized();
    }

    public function test_a_browser_keeps_the_limits_also_when_it_takes_push(): void
    {
        $t = $this->teacher();
        $this->login($t);
        $this->web('PUT', 'push-device', ['device_uuid' => self::PHONE, 'platform' => 'web', 'app_version' => 'web', 'push_token' => 'tok'])->assertOk();
        $this->assertArrayNotHasKey(LastingLogin::COOKIE, $this->jar);
        $this->travel(121)->minutes();
        $this->web('GET', 'auth/me')->assertUnauthorized();
        // a Bearer client that names a phone gets nothing lasting either
        $this->api('PUT', $this->host, 'push-device', $t, ['device_uuid' => self::PHONE, 'platform' => 'android', 'app_version' => '1.2.0', 'push_token' => null])->assertOk()->assertCookieMissing(LastingLogin::COOKIE);
        $this->assertSame(0, $t->tokens()->where('name', 'like', LastingLogin::PREFIX . '%')->count());
    }

    public function test_an_admin_and_accountant_need_the_app_that_can_lock(): void
    {
        $accountant = $this->makeUser($this->i, 'accountant');
        foreach ([$this->admin, $accountant] as $u) {
            $this->jar = [];
            $this->login($u);
            $this->phone('1.1.0')->assertOk();
            $this->assertArrayNotHasKey(LastingLogin::COOKIE, $this->jar);
            $this->phone('1.2.0')->assertOk();            // the app was updated
            $this->assertArrayHasKey(LastingLogin::COOKIE, $this->jar);
        }
        $this->jar = [];
        $this->login($this->teacher());
        $this->phone('1.1.0')->assertOk();
        $this->assertArrayHasKey(LastingLogin::COOKIE, $this->jar);
    }

    public function test_what_ends_it(): void
    {
        $t = $this->teacher();
        $start = function (string $password = 'Secret@1234') use ($t) {
            $this->jar = [];
            $this->login($t, $password);
            $this->phone()->assertOk();
            $this->assertArrayHasKey(LastingLogin::COOKIE, $this->jar);
        };
        $over = function (string $why) {
            unset($this->jar[config('session.cookie')]);
            $this->web('GET', 'auth/me')->assertUnauthorized();
            $this->assertTrue(true, $why);
        };
        $start();
        $kept = $this->jar;
        $this->web('POST', 'auth/logout')->assertOk();
        $this->assertArrayNotHasKey(LastingLogin::COOKIE, $this->jar);
        $this->jar = $kept;                               // even with a copy of the cookie
        $over('logout');
        $this->assertArrayNotHasKey(LastingLogin::COOKIE, $this->jar, 'a dead one is taken out of the browser');

        $start();
        $this->web('POST', 'auth/logout-all')->assertOk();
        $over('logout everywhere');
        $start();
        $this->api('POST', $this->host, "admin/users/{$t->id}/force-logout", $this->admin)->assertOk();
        $over('force logout');
        $start();
        $this->app->instance('request', \Illuminate\Http\Request::create('/'));
        $this->app['auth']->forgetGuards();               // somebody else sets it: the office, or the reset by a code
        Tenancy::as($this->i, fn () => $t->fresh()->update(['password' => 'Other@12345']));
        $over('password');
        $start('Other@12345');
        Tenancy::as($this->i, fn () => $this->row()->forceFill(['revoked_at' => now()])->save());
        $over('revoked');
        Tenancy::as($this->i, fn () => $this->row()->forceFill(['revoked_at' => null, 'attendance_status' => 'approved'])->save());
        $start('Other@12345');
        $this->api('POST', $this->host, "presence/phones/{$this->row()->id}/decision", $this->admin, ['decision' => 'revoke'])->assertOk();
        $over('the attendance phone taken away');
        $this->login($t, 'Other@12345');
        $this->phone()->assertOk();
        $this->assertArrayNotHasKey(LastingLogin::COOKIE, $this->jar, 'a phone taken away gets the usual limits');
        Tenancy::as($this->i, fn () => $this->row()->forceFill(['attendance_status' => null])->save());
        $start('Other@12345');
        Tenancy::as($this->i, fn () => $t->fresh()->update(['is_active' => false]));
        $over('deactivated');
    }

    public function test_wrong_passwords_of_somebody_else_and_other_sign_ins_do_not_end_it(): void
    {
        $t = $this->teacher();
        $this->login($t);
        $this->phone();
        $phone = $this->jar;
        $this->jar = [];
        for ($n = 0; $n < 5; $n++) {
            $this->travel(1)->minutes();
            $this->web('POST', 'auth/login', ['login' => $t->email, 'password' => 'wrong'])->assertUnauthorized();
        }
        $this->assertNotNull($t->fresh()->locked_until);
        $this->jar = $phone;
        $this->web('GET', 'auth/me')->assertOk();
        for ($n = 0; $n < 7; $n++) app(TokenService::class)->issue($t->fresh(), request());
        $this->assertSame([5, 1], [$t->tokens()->where('name', 'web')->count(), $t->tokens()->where('name', LastingLogin::PREFIX . self::PHONE)->count()]);
        $this->web('GET', 'auth/me')->assertOk();
        // a new password from the phone itself leaves that phone signed in (as before), all others end
        $this->web('PATCH', 'auth/change-password', ['current_password' => 'Secret@1234', 'password' => 'Newer@12345', 'password_confirmation' => 'Newer@12345'])->assertOk();
        $this->later(8);
        $this->web('GET', 'auth/me')->assertOk();
        $this->assertSame(1, $t->tokens()->count());
    }

    public function test_another_person_on_the_phone_ends_the_login_before(): void
    {
        [$a, $b] = [$this->teacher(), $this->makeUser($this->i, 'parent')];
        $this->login($a);
        $this->phone();
        $this->login($b);
        $this->assertArrayNotHasKey(LastingLogin::COOKIE, $this->jar);
        $this->assertSame(0, $a->tokens()->count());
        $this->phone();
        $this->later(8);
        $this->web('GET', 'auth/me')->assertOk()->assertJsonPath('data.user.id', $b->id);
        // the cookie opens nothing in another institution, and the mobile API does not take the token
        $other = $this->makeInstitution('stay-y', 'school');
        $this->assertContains($this->web('GET', 'settings', [], $this->hostOf($other))->status(), [401, 403]);
        $this->app['auth']->forgetGuards();
        $this->defaultCookies = [];
        $this->getJson("http://{$this->host}/api/mobile/v1/devices", ['Authorization' => 'Bearer ' . $this->jar[LastingLogin::COOKIE]])->assertStatus(401);
    }

    public function test_the_approved_browser_of_a_teacher_or_staff_member_only(): void
    {
        $t = $this->teacher();
        $this->login($t);
        $this->web('POST', 'presence/browser', ['agreed' => true])->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertArrayHasKey(LastingLogin::COOKIE, $this->jar);
        $this->later(8);
        $this->web('GET', 'auth/me')->assertOk();
        // signed out by the person: the next sign-in here lasts again
        $this->web('POST', 'auth/logout')->assertOk();
        $this->login($t);
        $this->assertArrayHasKey(LastingLogin::COOKIE, $this->jar);
        $first = $this->jar;

        // a second browser waits, so it has the usual limits; once approved it stays and the first one does not
        $this->jar = [];
        $this->login($t);
        $this->web('POST', 'presence/browser', ['agreed' => true])->assertJsonPath('data.status', 'pending');
        $this->web('GET', 'auth/me')->assertOk();
        $this->assertArrayNotHasKey(LastingLogin::COOKIE, $this->jar);
        $id = Tenancy::as($this->i, fn () => MobileDevice::where('attendance_status', 'pending')->value('id'));
        $this->api('POST', $this->host, "presence/phones/{$id}/decision", $this->admin, ['decision' => 'approve'])->assertOk();
        $this->web('GET', 'auth/me')->assertOk();
        $this->assertArrayHasKey(LastingLogin::COOKIE, $this->jar);
        $second = $this->jar;
        $this->jar = $first;
        $this->web('GET', 'auth/me')->assertUnauthorized();
        $this->jar = $second;
        $this->later(8);
        $this->web('GET', 'auth/me')->assertOk();

        // an accountant with a staff record may give attendance in a browser, but keeps the limits there
        $this->jar = [];
        $acc = $this->makeUser($this->i, 'accountant');
        Tenancy::as($this->i, fn () => StaffMember::create(['user_id' => $acc->id, 'name' => 'X', 'employee_id' => 'S-1', 'designation' => 'Accountant', 'is_active' => true]));
        $this->login($acc);
        $this->web('POST', 'presence/browser', ['agreed' => true])->assertOk()->assertJsonPath('data.status', 'approved');
        $this->web('GET', 'auth/me')->assertOk();
        $this->assertArrayNotHasKey(LastingLogin::COOKIE, $this->jar);
    }

    public function test_the_salary_pages_that_ask_for_the_person_before_the_institution_work_too(): void
    {
        $this->login($this->admin);
        $this->phone();
        $this->later(8);
        $this->assertNotContains($this->web('GET', 'hr/salary-components')->status(), [401, 500]);
    }
}
