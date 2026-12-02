<?php

namespace Tests\Feature\Syllabus;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D246 SYLM.1: the bootstrap tells the menu whether the parent / student syllabus view is on; switching it shows at once (the
// cached bootstrap is cleared), and only `show_parents` leaves the syllabus settings
class SyllabusMenuSwitchTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_bootstrap_follows_the_syllabus_switch_at_once(): void
    {
        $i = $this->makeInstitution('sylm', 'school');
        $i->forceFill(['settings' => ['syllabus' => ['show_parents' => false, 'internal_note' => 'NOT-PUBLIC']]])->save();
        $admin = $this->makeUser($i, 'admin');
        $host = $this->hostOf($i);
        $this->assertSame(['show_parents' => false], $this->getJson("http://{$host}/api/v1/bootstrap")->assertOk()->json('data.settings.syllabus'));   // now cached
        $this->api('PUT', $host, 'syllabus/settings', $admin, ['show_parents' => true])->assertOk();
        $boot = $this->getJson("http://{$host}/api/v1/bootstrap")->assertOk();
        $this->assertSame(['show_parents' => true], $boot->json('data.settings.syllabus'));
        $this->assertStringNotContainsString('NOT-PUBLIC', $boot->getContent());
    }
}
