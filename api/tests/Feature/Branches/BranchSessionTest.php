<?php

namespace Tests\Feature\Branches;

use App\Models\{AuditLog, Institution, Student, User};
use App\Services\StudentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D250 MB.2: the comparative report and the head office admin working inside a branch - a one-time code, a branch-only token,
// full admin rights there, every entry / write / exit in the branch's audit log, never another head office's branch, own row
// never written from the branch.
class BranchSessionTest extends TestCase
{
    use RefreshDatabase;

    private function setUpBranches(): array
    {
        $head = $this->makeInstitution('hq', 'school');
        $branch = $this->makeInstitution('hq-mirpur', 'school');
        $branch->forceFill(['parent_institution_id' => $head->id, 'branch_name' => 'Mirpur'])->save();
        $head->forceFill(['is_head_office' => true])->save();
        $other = $this->makeInstitution('elsewhere', 'school');
        $admin = $this->makeUser($head, 'admin');
        Tenancy::as($head, fn () => app(StudentService::class)->create(['name' => 'H1', 'guardian_phone' => '01711000009'], null, []));
        Tenancy::as($branch, function () {
            app(StudentService::class)->create(['name' => 'B1', 'guardian_phone' => '01711000010'], null, []);
            app(StudentService::class)->create(['name' => 'B2', 'guardian_phone' => '01711000011'], null, []);
        });
        return [$head, $branch, $other, $admin];
    }

    private function enter(Institution $head, Institution $branch, User $admin): string
    {
        $code = $this->api('POST', $this->hostOf($head), "branches/{$branch->id}/enter", $admin)->assertOk()->json('data.code');
        return $this->json('POST', 'http://' . $this->hostOf($branch) . '/api/v1/branch-session/start', ['code' => $code])->assertOk()->json('data.token');
    }

    private function as(string $host, string $token, string $method, string $path, array $data = [])
    {
        $this->app['auth']->forgetGuards();
        return $this->json($method, "http://{$host}/api/v1/{$path}", $data, ['Authorization' => 'Bearer ' . $token]);
    }

    public function test_the_comparative_report(): void
    {
        [$head, $branch, , $admin] = $this->setUpBranches();
        $rows = $this->api('GET', $this->hostOf($head), 'branches/report', $admin)->assertOk()->json('data.rows');
        $this->assertSame([[$head->id, true, 1], [$branch->id, false, 2]], array_map(fn ($r) => [$r['id'], $r['is_head_office'], $r['students']], $rows));
        $this->assertSame(['0.00', '0.00', null], [$rows[1]['collected_this_month'], $rows[1]['dues'], $rows[1]['attendance_today']['rate']]);
        $branch->forceFill(['status' => 'suspended'])->save();
        $this->assertCount(1, $this->api('GET', $this->hostOf($head), 'branches/report', $admin)->json('data.rows'));
    }

    public function test_the_head_office_admin_enters_works_and_leaves_a_branch(): void
    {
        [$head, $branch, $other, $admin] = $this->setUpBranches();
        $bh = $this->hostOf($branch);
        $this->api('GET', $bh, 'students', $admin)->assertStatus(403);                       // an ordinary token never works in a branch
        $this->api('POST', $this->hostOf($head), "branches/{$other->id}/enter", $admin)->assertStatus(404);   // not my branch

        $token = $this->enter($head, $branch, $admin);
        // the code is single use
        $code = $this->api('POST', $this->hostOf($head), "branches/{$branch->id}/enter", $admin)->json('data.code');
        $this->json('POST', "http://{$bh}/api/v1/branch-session/start", ['code' => $code])->assertOk();
        $this->json('POST', "http://{$bh}/api/v1/branch-session/start", ['code' => $code])->assertStatus(422)->assertJsonPath('error', 'branch_entry_invalid');
        $this->json('POST', 'http://' . $this->hostOf($other) . '/api/v1/branch-session/start', ['code' => str_repeat('a', 48)])->assertStatus(422);

        // in the branch: full admin, sees the branch's data, the banner state
        $this->assertSame(2, count($this->as($bh, $token, 'GET', 'students')->assertOk()->json('data')));
        $state = $this->as($bh, $token, 'GET', 'branch-session')->assertOk()->json('data');
        $this->assertSame([true, $head->id, $branch->id], [$state['active'], $state['head_office']['id'], $state['branch']['id']]);
        $this->assertSame($this->hostOf($head), $state['head_office']['host']);
        // D250 MB.3: "who am I" works in the branch (the screens need it); the same token on the head office host does not
        $this->assertSame($branch->id, $this->as($bh, $token, 'GET', 'auth/me')->assertOk()->json('data.institution.id'));
        $this->as($this->hostOf($head), $token, 'GET', 'auth/me')->assertStatus(403);
        $this->as($bh, $token, 'POST', 'students', ['gender' => 'male', 'religion' => 'islam', 'name' => 'B3', 'guardian_phone' => '01711000012'])->assertSuccessful();
        $this->assertSame(3, Tenancy::as($branch, fn () => Student::count()));
        $this->assertSame(1, Tenancy::as($head, fn () => Student::count()));
        $this->assertSame($head->id, $admin->fresh()->institution_id);                       // never moved, never added to the branch
        $this->assertSame(0, User::where('institution_id', $branch->id)->where('id', $admin->id)->count());

        // the branch token never works on the head office or another host
        $this->as($this->hostOf($head), $token, 'GET', 'students')->assertStatus(403);
        $this->as($this->hostOf($other), $token, 'GET', 'students')->assertStatus(403);

        // the branch's audit log: entry, the write marked with the head office, exit
        $this->as($bh, $token, 'POST', 'branch-session/leave')->assertOk();
        $logs = AuditLog::anyInstitution()->where('institution_id', $branch->id)->orderBy('id')->get();
        $this->assertTrue($logs->contains('action', 'branch.head_office_entered'));
        $this->assertTrue($logs->contains('action', 'branch.head_office_left'));
        $write = $logs->firstWhere('action', 'branch.head_office_action');
        $this->assertSame(['POST', 'api/v1/students', $head->id, $admin->id], [$write->new_data['method'], $write->new_data['route'],
            $write->new_data['by_head_office']['head_office_id'], $write->new_data['by_head_office']['user_id']]);
        $this->assertSame(0, AuditLog::anyInstitution()->where('institution_id', $branch->id)->where('user_id', $admin->id)
            ->where('action', 'not like', 'branch.%')->get()->filter(fn ($l) => !isset($l->new_data['by_head_office']))->count());
        $this->as($bh, $token, 'GET', 'students')->assertStatus(401);                         // the token is gone
        $this->assertFalse($this->api('GET', $this->hostOf($head), 'branch-session', $admin)->json('data.active'));

        // own row is never written from the branch
        $token = $this->enter($head, $branch, $admin);
        $this->as($bh, $token, 'PUT', 'auth/locale', ['locale' => 'en'])->assertStatus(403);
        $this->assertNotSame('en', $admin->fresh()->locale);
        // D365 PUSH.2: nor the own phone, which stays registered at the head office, nor the own push choice
        $phone = ['device_uuid' => '6f1c2d3e-4b5a-4c6d-8e7f-0a1b2c3d4e5f', 'platform' => 'android', 'app_version' => '1.1.0', 'push_token' => 'tok'];
        $this->api('PUT', $this->hostOf($head), 'push-device', $admin, $phone)->assertOk()->assertJsonPath('data.registered', true);
        $this->as($bh, $token, 'PUT', 'push-device', $phone)->assertOk()->assertJsonPath('data.registered', false);
        $this->as($bh, $token, 'PUT', 'push-preference', ['on' => false])->assertStatus(403);
        $this->assertSame([[$head->id, 'tok']], \App\Models\MobileDevice::anyInstitution()->get()->map(fn ($d) => [$d->institution_id, $d->push_token])->all());
        $this->assertNull($admin->fresh()->notification_preferences);

        // a suspended branch, or the module switched off at the head office, ends the session
        $branch->forceFill(['status' => 'suspended'])->save();
        $this->as($bh, $token, 'GET', 'students')->assertStatus(403);
        $this->api('POST', $this->hostOf($head), "branches/{$branch->id}/enter", $admin)->assertStatus(409)->assertJsonPath('error', 'branch_entry_refused');
        $branch->forceFill(['status' => 'active'])->save();
        $head->forceFill(['enabled_modules' => ['multi_branch' => false]])->save();
        app(\App\Services\ThemeService::class)->flush($head);
        $this->as($bh, $token, 'GET', 'students')->assertStatus(403);
        // a teacher of the head office can do none of this
        $head->forceFill(['enabled_modules' => null])->save();
        app(\App\Services\ThemeService::class)->flush($head);
        $this->api('POST', $this->hostOf($head), "branches/{$branch->id}/enter", $this->makeUser($head, 'teacher'))->assertStatus(403);
    }
}
