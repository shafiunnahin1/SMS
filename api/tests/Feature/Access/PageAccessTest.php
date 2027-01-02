<?php

namespace Tests\Feature\Access;

use App\Models\{AdminPageGrant, Subject, User};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D322 (2) ACC.1: a granted admin page is view (reads only; a write is 403 page_view_only) or edit (full); none is 403
// page_not_granted; a grant saved without an access (every grant before D322) reads as edit; the session lists view / edit per page.
class PageAccessTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    private function panel(string $method, string $host, string $path, User $as, array $data = [])
    {
        $this->app['auth']->forgetGuards();
        return $this->json($method, "http://{$host}/api/v1/{$path}", $data,
            ['Authorization' => 'Bearer ' . $as->createToken('t')->plainTextToken, 'X-Admin-Panel' => '1']);
    }

    public function test_view_reads_only_edit_writes_and_old_grants_are_edit(): void
    {
        $s = $this->school('pacc');
        $o = $this->school('pacc2');
        $h = $s['host'];
        $karim = $s['karimUser'];
        $karim->forceFill(['must_change_password' => false])->save();
        $body = fn (string $name) => ['program_id' => $s['p']->id, 'name' => $name, 'full_marks' => 100, 'pass_marks' => 33];

        // view: reads, but a write is refused with its own code
        $this->api('PUT', $h, "admin/users/{$karim->id}/page-grants", $s['admin'], ['pages' => ['subjects', 'batches'], 'access' => ['subjects' => 'view']])->assertOk()
            ->assertJsonPath('data.access', ['batches' => 'edit', 'subjects' => 'view']);
        $this->api('GET', $h, 'auth/me', $karim)->assertJsonPath('data.user.admin_page_access', ['batches' => 'edit', 'subjects' => 'view']);
        $row = collect($this->api('GET', $h, 'admin/page-grants', $s['admin'])->json('data.people'))->firstWhere('user_id', $karim->id);
        $this->assertSame(['batches' => 'edit', 'subjects' => 'view'], $row['access']);
        $this->panel('GET', $h, 'subjects', $karim)->assertOk();
        $this->panel('POST', $h, 'subjects', $karim, $body('View Only'))->assertForbidden()->assertJsonPath('error', 'page_view_only');
        Tenancy::as($s['i'], fn () => $this->assertFalse(Subject::where('name', 'View Only')->exists()));
        // edit on another page in the same session
        $this->panel('POST', $h, 'batches', $karim, ['program_id' => $s['p']->id, 'name' => 'C'])->assertCreated();
        // none: refused as before
        $this->panel('POST', $h, 'programs', $karim, ['name' => 'Class 12'])->assertForbidden()->assertJsonPath('error', 'page_not_granted');

        // edit: writes
        $this->api('PUT', $h, "admin/users/{$karim->id}/page-grants", $s['admin'], ['pages' => ['subjects'], 'access' => ['subjects' => 'edit']])->assertOk();
        $this->panel('POST', $h, 'subjects', $karim, $body('Edited'))->assertCreated();
        $this->api('PUT', $h, "admin/users/{$karim->id}/page-grants", $s['admin'], ['pages' => ['subjects'], 'access' => ['subjects' => 'own']])->assertStatus(422);

        // a grant stored before D322 (no access given) reads as edit
        Tenancy::as($s['i'], function () use ($karim) {
            AdminPageGrant::where('user_id', $karim->id)->delete();
            DB::table('admin_page_grants')->insert(['institution_id' => \App\Support\Tenancy::current()->id, 'user_id' => $karim->id, 'page_key' => 'subjects', 'created_at' => now(), 'updated_at' => now()]);   // guard:allow(C7) the old row shape, as a migration leaves it
            $this->assertSame('edit', AdminPageGrant::where('user_id', $karim->id)->value('access'));
        });
        $this->panel('POST', $h, 'subjects', $karim, $body('Old Grant'))->assertCreated();

        // another institution untouched
        Tenancy::as($o['i'], fn () => $this->assertSame(0, AdminPageGrant::count()));
    }
}
