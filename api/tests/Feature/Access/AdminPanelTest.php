<?php

namespace Tests\Feature\Access;

use App\Models\{AuditLog, Subject, User};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D312 (3)(4) DLG.3: with X-Admin-Panel: 1 a granted teacher / accountant / staff member is handled as admin on the routes of a
// granted page and on shared lookups, for that request only; other admin pages, principal-only and unmapped routes get 403
// page_not_granted; without the header nothing changes; the stored role never changes.
class AdminPanelTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    private function panel(string $method, string $host, string $path, User $as, array $data = [])
    {
        $this->app['auth']->forgetGuards();
        return $this->json($method, "http://{$host}/api/v1/{$path}", $data,
            ['Authorization' => 'Bearer ' . $as->createToken('t')->plainTextToken, 'X-Admin-Panel' => '1']);
    }

    public function test_a_granted_teacher_works_as_admin_on_granted_pages_only(): void
    {
        $s = $this->school('apanel');
        $h = $s['host'];
        $karim = $s['karimUser'];
        $karim->forceFill(['must_change_password' => false])->save();
        $this->api('PUT', $h, "admin/users/{$karim->id}/page-grants", $s['admin'], ['pages' => ['subjects']])->assertOk();
        $body = ['program_id' => $s['p']->id, 'name' => 'Panel Maths', 'full_marks' => 100, 'pass_marks' => 33];
        // D312 (5) DLG.5: the session tells the user their granted pages (the admin holds none)
        $this->api('GET', $h, 'auth/me', $karim)->assertOk()->assertJsonPath('data.user.admin_pages', ['subjects']);
        $this->api('GET', $h, 'auth/me', $s['admin'])->assertOk()->assertJsonPath('data.user.admin_pages', []);

        // without the header: the teacher's own rights only
        $this->api('POST', $h, 'subjects', $karim, $body)->assertForbidden();
        // the granted page: handled as admin
        $this->panel('POST', $h, 'subjects', $karim, $body)->assertCreated();
        Tenancy::as($s['i'], fn () => $this->assertTrue(Subject::where('name', 'Panel Maths')->exists()));
        // a shared lookup
        $this->panel('GET', $h, 'teachers', $karim)->assertOk();
        // a page not granted, a principal-only route, never-grantable pages
        $this->panel('POST', $h, 'batches', $karim, ['program_id' => $s['p']->id, 'name' => 'C'])->assertForbidden()->assertJsonPath('error', 'page_not_granted');
        $this->panel('GET', $h, 'admin/page-grants', $karim)->assertForbidden()->assertJsonPath('error', 'page_not_granted');
        $this->panel('PUT', $h, "admin/users/{$karim->id}/page-grants", $karim, ['pages' => ['batches']])->assertForbidden()->assertJsonPath('error', 'page_not_granted');
        // the stored role never changes
        $this->assertSame('teacher', User::find($karim->id)->role);
        // the grant is taken away: refused again
        $this->api('PUT', $h, "admin/users/{$karim->id}/page-grants", $s['admin'], ['pages' => []])->assertOk();
        $this->panel('POST', $h, 'subjects', $karim, ['name' => 'Again'] + $body)->assertForbidden()->assertJsonPath('error', 'page_not_granted');
        // the work is audited as the person who did it
        Tenancy::as($s['i'], fn () => $this->assertSame(0, AuditLog::where('user_id', $s['admin']->id)->where('action', 'like', 'subject%')->count()));
    }

    public function test_an_accountant_keeps_their_own_rights_and_another_institution_is_untouched(): void
    {
        $s = $this->school('apanel2');
        $o = $this->school('apanel3');
        $acc = $this->makeUser($s['i'], 'accountant');
        // no grant: their own fee routes still work in the panel, an admin page does not
        $this->panel('GET', $s['host'], 'fees/payments', $acc)->assertOk();
        $this->panel('GET', $s['host'], 'batches', $acc)->assertOk();   // a shared lookup
        $this->panel('POST', $s['host'], 'subjects', $acc, ['program_id' => $s['p']->id, 'name' => 'X'])->assertForbidden()->assertJsonPath('error', 'page_not_granted');
        // a grant in one institution is nothing on another's host
        $this->api('PUT', $s['host'], "admin/users/{$acc->id}/page-grants", $s['admin'], ['pages' => ['subjects']])->assertOk();
        $this->panel('POST', $o['host'], 'subjects', $acc, ['program_id' => $o['p']->id, 'name' => 'X'])->assertForbidden();
        Tenancy::as($o['i'], fn () => $this->assertFalse(Subject::where('name', 'X')->exists()));
        // an admin with the header is still the admin
        $this->panel('GET', $s['host'], 'admin/page-grants', $s['admin'])->assertOk();
    }
}
