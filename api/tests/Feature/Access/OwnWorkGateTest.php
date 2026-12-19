<?php

namespace Tests\Feature\Access;

use App\Models\{AdminPageGrant, User};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D353 (2) ONEP.1: a teacher's own work on an admin page set to "none" is refused (403 page_not_granted), also without the panel
// header; a ticked page (view or edit) keeps it; own matters (leave, notices, payouts) and shared lists stay; the switch turns it off.
class OwnWorkGateTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    private function grant(array $s, User $u, string $key, string $access = 'edit'): void
    {
        Tenancy::as($s['i'], fn () => AdminPageGrant::create(['user_id' => $u->id, 'page_key' => $key, 'access' => $access]));
    }

    public function test_none_refuses_own_work_a_grant_keeps_it_and_own_matters_stay(): void
    {
        config(['auth_policy.own_work_gate' => true]);
        $s = $this->school('owg');
        $h = $s['host'];
        $karim = $s['karimUser'];
        $karim->forceFill(['must_change_password' => false])->save();
        $att = 'attendance?batch_id=' . $s['a']->id . '&date=2026-03-10';

        // none: own attendance, own sections and exams are refused
        $this->api('GET', $h, $att, $karim)->assertForbidden()->assertJsonPath('error', 'page_not_granted');
        $this->api('GET', $h, 'teacher/batches', $karim)->assertForbidden()->assertJsonPath('error', 'page_not_granted');
        // own matters and shared lists stay
        $this->api('GET', $h, 'notices', $karim)->assertOk();
        $this->assertNotSame('page_not_granted', $this->api('GET', $h, 'teacher/leave', $karim)->json('error'));   // own leave request
        $this->api('GET', $h, 'teacher/dashboard', $karim)->assertOk();
        $this->api('GET', $h, 'students', $karim)->assertOk();   // a shared list (LOOKUP)

        // view or edit: own work is back (view only blocks writes on the admin page, not their own role's work)
        $this->grant($s, $karim, 'attendance', 'view');
        $this->assertNotSame('page_not_granted', $this->api('GET', $h, $att, $karim)->json('error'));   // back to their own role's rules
        $this->grant($s, $karim, 'batches');
        $this->api('GET', $h, 'teacher/batches', $karim)->assertOk();
        // an older "results" grant still opens the exams page's work
        $s['otherUser']->forceFill(['must_change_password' => false])->save();
        $this->assertSame('page_not_granted', $this->api('GET', $h, 'exam-groups', $s['otherUser'])->json('error'));
        $this->grant($s, $s['otherUser'], 'results');
        $this->assertNotSame('page_not_granted', $this->api('GET', $h, 'exam-groups', $s['otherUser'])->json('error'));

        // the owner's switch turns it off
        config(['auth_policy.own_work_gate' => false]);
        $this->assertNotSame('page_not_granted', $this->api('GET', $h, 'teacher/batches', $s['otherUser'])->json('error'));
    }
}
