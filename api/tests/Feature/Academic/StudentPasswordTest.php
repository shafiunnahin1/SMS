<?php

namespace Tests\Feature\Academic;

use App\Models\{AuditLog, Batch, Program, Student, Teacher, User};
use App\Services\{DepartmentService, StudentService};
use App\Services\Export\ExportMap;
use App\Services\Privacy\StudentErasureService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Hash};
use Tests\Feature\Access\PanelRequests;
use Tests\TestCase;

// D381 STPW.1: a student's generated password - made with the account, seen and made anew only by those who may edit the student,
// gone from sight once the student sets an own one.
class StudentPasswordTest extends TestCase
{
    use RefreshDatabase, PanelRequests;

    private function world(string $slug = 'stpw'): array
    {
        $i = $this->makeInstitution($slug, 'school');
        $w = ['i' => $i, 'h' => $this->hostOf($i), 'admin' => $this->makeUser($i, 'admin'), 'teacher' => $this->makeUser($i, 'teacher')];
        foreach (['admin', 'teacher'] as $r) $w[$r]->forceFill(['must_change_password' => false])->save();
        return $w + Tenancy::as($i, function () use ($w) {
            $p = Program::create(['name' => 'Class 9']);
            $teacher = Teacher::where('user_id', $w['teacher']->id)->first() ?? Teacher::create(['user_id' => $w['teacher']->id, 'employee_id' => 'T-1']);
            $a = Batch::create(['program_id' => $p->id, 'name' => 'A', 'status' => 'running', 'teacher_id' => $teacher->id]);
            $b = Batch::create(['program_id' => $p->id, 'name' => 'B', 'status' => 'running']);
            $make = fn ($n, $x) => app(StudentService::class)->create(['name' => $n], $x, []);
            return ['own' => $make('Own', $a), 'far' => $make('Far', $b)];
        });
    }

    private function user(array $w, string $who): User { return User::findOrFail($w[$who]->user_id); }

    public function test_a_new_student_gets_eight_digits_that_work_as_they_are(): void
    {
        $w = $this->world();
        $u = $this->user($w, 'own');
        $this->assertMatchesRegularExpression('/^\d{8}$/', $u->issued_password);
        $this->assertNotSame($u->issued_password, $this->user($w, 'far')->issued_password);
        $this->assertFalse(Hash::check($w['own']->student_id, $u->password), 'the ID is no password any more');
        $this->assertStringNotContainsString($u->issued_password, (string) DB::table('users')->where('id', $u->id)->value('issued_password'), 'kept encrypted');
        $this->api('POST', $w['h'], 'auth/login', null, ['login' => $w['own']->student_id, 'password' => $u->issued_password])->assertOk()->assertJsonPath('data.must_change_password', false);

        // never in a list, a profile, the model's own array or an export
        $this->assertArrayNotHasKey('issued_password', $u->toArray());
        foreach (['students', "students/{$w['own']->id}"] as $path) $this->assertStringNotContainsString($u->issued_password, $this->api('GET', $w['h'], $path, $w['admin'])->assertOk()->getContent());
        foreach (['export', 'backup'] as $kind) $this->assertContains('users.issued_password', app(ExportMap::class)->nulledColumns($kind, true));
    }

    public function test_the_admin_sees_it_and_makes_a_new_one(): void
    {
        $w = $this->world(); $id = $w['own']->id;
        $u = $this->user($w, 'own'); $old = $u->issued_password;
        $this->assertStringContainsString('no-store', $this->api('POST', $w['h'], "students/{$id}/password/show", $w['admin'])->assertOk()->assertJsonPath('data.password', $old)->headers->get('Cache-Control'));

        $u->createToken('phone');
        $u->forceFill(['locked_until' => now()->addHour(), 'failed_login_attempts' => 3])->saveQuietly();
        $new = $this->api('POST', $w['h'], "students/{$id}/password", $w['admin'])->assertOk()->json('data.password');
        $this->assertMatchesRegularExpression('/^\d{8}$/', $new);
        $this->assertNotSame($old, $new);
        $u->refresh();
        $this->assertSame([$new, 0, null, 0], [$u->issued_password, $u->tokens()->count(), $u->locked_until, $u->failed_login_attempts]);
        $this->api('POST', $w['h'], 'auth/login', null, ['login' => $w['own']->student_id, 'password' => $old])->assertStatus(401);
        $this->api('POST', $w['h'], 'auth/login', null, ['login' => $w['own']->student_id, 'password' => $new])->assertOk();

        Tenancy::as($w['i'], function () use ($w, $id, $old, $new) {
            $logs = AuditLog::whereIn('action', ['student.password_shown', 'student.password_renewed'])->orderBy('id')->get();
            $this->assertSame([['student.password_shown', $w['admin']->id, $id], ['student.password_renewed', $w['admin']->id, $id]], $logs->map(fn ($l) => [$l->action, $l->user_id, $l->model_id])->all());
            $all = AuditLog::get()->toJson();
            $this->assertStringNotContainsString($old, $all);
            $this->assertStringNotContainsString($new, $all);
        });
    }

    public function test_the_students_own_password_is_never_seen(): void
    {
        $w = $this->world(); $u = $this->user($w, 'own');
        $this->api('PATCH', $w['h'], 'auth/change-password', $u, ['current_password' => $u->issued_password, 'password' => 'Golap77', 'password_confirmation' => 'Golap77'])->assertOk();
        $this->assertNull($u->fresh()->issued_password);
        $this->api('POST', $w['h'], "students/{$w['own']->id}/password/show", $w['admin'])->assertOk()->assertJsonPath('data.password', null);
        // an erased account keeps none and has no buttons
        $far = $this->user($w, 'far');
        Tenancy::as($w['i'], fn () => app(StudentErasureService::class)->anonymize(Student::findOrFail($w['far']->id), $w['admin']->id));
        $this->assertNull(User::withTrashed()->find($far->id)?->issued_password);
        $this->assertContains($this->api('POST', $w['h'], "students/{$w['far']->id}/password", $w['admin'])->status(), [404, 409]);
    }

    public function test_only_those_who_may_edit_the_student_get_an_answer(): void
    {
        $w = $this->world(); $h = $w['h']; $own = "students/{$w['own']->id}"; $far = "students/{$w['far']->id}";
        foreach (['/password/show', '/password'] as $p) {
            $this->api('POST', $h, $own . $p, $w['teacher'])->assertOk();
            $this->api('POST', $h, $far . $p, $w['teacher'])->assertForbidden();
            foreach (['student', 'parent', 'accountant'] as $r) {
                $x = $r === 'student' ? $this->user($w, 'far') : ($w[$r] ??= tap($this->makeUser($w['i'], $r))->forceFill(['must_change_password' => false]));
                $this->api('POST', $h, $own . $p, $x)->assertForbidden();
            }
            // another institution's admin
            $o = $w['o'] ??= $this->world('stpwb');
            $this->api('POST', $o['h'], $own . $p, $o['admin'])->assertNotFound();
        }
        $this->assertTrue($this->api('GET', $h, $own, $w['teacher'])->json('can_manage_password'));
        $this->assertFalse($this->api('GET', $h, $far, $w['teacher'])->json('can_manage_password'));

        // the students page ticked: "edit" answers for every student, "view" for none beyond the own classes
        $this->tick($w['teacher'], ['students' => 'edit']);
        $this->panel('POST', $h, "{$far}/password/show", $w['teacher'])->assertOk();
        $this->tick($w['teacher'], ['students' => 'view']);
        $this->panel('POST', $h, "{$far}/password/show", $w['teacher'])->assertForbidden();
        $this->tick($w['accountant'], ['students' => 'view']);
        $this->panel('POST', $h, "{$own}/password/show", $w['accountant'])->assertForbidden();
    }

    public function test_staff_need_the_key_in_the_selected_department(): void
    {
        $w = $this->world(); $i = $w['i'];
        $i->forceFill(['staff_department_mode' => 'department'])->save();
        $staff = tap($this->makeUser($i, 'institution_staff'))->forceFill(['must_change_password' => false, 'is_active' => true]); $staff->save();
        [$office, $other] = Tenancy::as($i, function () use ($w, $staff) {
            $s = app(DepartmentService::class); $out = [];
            foreach (['Office' => ['staff.student.update'], 'Library' => ['staff.student.show']] as $name => $keys) {
                $d = $s->create($w['admin'], ['name' => $name]); $m = $s->addMember($w['admin'], $d->id, ['user_id' => $staff->id]);
                $s->assignDuties($w['admin'], $m->id, ['duty_ids' => [$s->createDuty($w['admin'], $d->id, ['code' => 'D' . $d->id, 'name' => $name, 'permission_keys' => $keys])->id]]);
                $out[] = $d->id;
            }
            return $out;
        });
        $as = function (?int $dep) use ($w, $staff) {
            $this->app['auth']->forgetGuards();
            return $this->json('POST', "http://{$w['h']}/api/v1/students/{$w['own']->id}/password/show", [], ['Authorization' => 'Bearer ' . $staff->createToken('t')->plainTextToken] + ($dep ? ['X-Department-Id' => (string) $dep] : []));
        };
        $as($office)->assertOk();
        $as($other)->assertForbidden();
        $this->assertNotSame(200, $as(null)->status());
    }

    public function test_the_deployment_command_replaces_id_passwords_once(): void
    {
        $w = $this->world(); $i = $w['i'];
        $set = fn (string $who, string $password, bool $first) => tap($this->user($w, $who), fn ($u) => $u->forceFill(['password' => $password, 'issued_password' => null, 'must_change_password' => $first])->saveQuietly());
        $old = $set('own', $w['own']->student_id, true);            // never changed
        $kept = $set('far', 'Golap77', false);                      // an own password
        $o = $this->world('stpwold');                               // an ID converted later (D160): the old ID is the password; the institution is suspended
        $conv = tap(User::findOrFail($o['own']->user_id), fn ($u) => $u->forceFill(['password' => 'DHA-2026-0001', 'issued_password' => null, 'must_change_password' => true])->saveQuietly());
        Tenancy::as($o['i'], fn () => AuditLog::record('student.id_converted', $o['own'], ['old' => 'DHA-2026-0001', 'new' => $o['own']->student_id], $o['admin']->id));
        $o['i']->forceFill(['status' => 'suspended'])->save();
        $hash = $kept->fresh()->password;

        $this->artisan('students:issue-passwords')->expectsOutput('2 student(s) got a generated password')->assertSuccessful();
        foreach ([$old, $conv] as $u) {
            $u->refresh();
            $this->assertMatchesRegularExpression('/^\d{8}$/', $u->issued_password);
            $this->assertTrue(Hash::check($u->issued_password, $u->password));
            $this->assertFalse($u->must_change_password);
        }
        $this->assertSame([$hash, null], [$kept->fresh()->password, $kept->fresh()->issued_password]);
        $first = $old->issued_password;
        $this->artisan('students:issue-passwords')->expectsOutput('0 student(s) got a generated password')->assertSuccessful();
        $this->assertSame($first, $old->fresh()->issued_password);
    }
}
