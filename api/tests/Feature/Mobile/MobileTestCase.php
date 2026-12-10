<?php

namespace Tests\Feature\Mobile;

use App\Models\Institution;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Auth\AuthTestCase;

// D273 RM.1: helpers for the mobile app's API (/api/mobile/v1 on the institution's own host)
abstract class MobileTestCase extends AuthTestCase
{
    protected const UUID_A = '6f1c2d3e-4b5a-4c6d-8e7f-0a1b2c3d4e5f';
    protected const UUID_B = '7a2b3c4d-5e6f-4a7b-9c8d-1e2f3a4b5c6d';

    protected function mobile(string $method, string $host, string $path, ?string $token = null, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        return $this->json($method, "http://{$host}/api/mobile/v1/" . ltrim($path, '/'), $data, $token ? ['Authorization' => "Bearer {$token}"] : []);
    }

    protected function mobileLogin(string $host, string $login, string $uuid = self::UUID_A, string $password = self::PASSWORD): TestResponse
    {
        return $this->mobile('POST', $host, 'auth/login', null,
            ['login' => $login, 'password' => $password, 'device_uuid' => $uuid, 'app_version' => '1.0.0', 'platform' => 'android']);
    }

    /** Signs a user in on a phone and returns the phone token */
    protected function phoneToken(Institution $i, string $login, string $uuid = self::UUID_A): string
    {
        return $this->mobileLogin($this->hostOf($i), $login, $uuid)->assertOk()->json('data.token');
    }
}
