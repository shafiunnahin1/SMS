<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// A guest API request without `Accept: application/json` (curl, a monitor) must get the 401 envelope, not a 500 from a
// missing login-redirect route. Seen on the live site after the EXM deploy (2026-12-14).
class GuestApiWithoutJsonAcceptTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_without_a_json_accept_header_gets_401_not_500(): void
    {
        $school = $this->makeInstitution('noaccept');
        $res = $this->call('GET', 'http://'.$this->hostOf($school).'/api/v1/exam-groups', [], [], [], ['HTTP_ACCEPT' => '*/*']);
        $res->assertStatus(401);
        $this->assertSame('unauthenticated', $res->json('error'));
    }
}
