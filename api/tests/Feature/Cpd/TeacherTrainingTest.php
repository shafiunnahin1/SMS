<?php

namespace Tests\Feature\Cpd;

use App\Models\{Teacher, TeacherTraining, TrainingProgram, User};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Queue, Storage};
use Tests\TestCase;

// D244 CPD.1 (advanced-features.md section 10): programmes with a Decimal cost (never an expense), enrolling many at once with one
// in-app notice each, completing (programme hours by default, certificate on the private disk) and cancelling, nothing deleted; a
// teacher's own list, total hours and self-reported training; the admin corrects a self-reported entry; the per-teacher report;
// staff keys; coaching without the module; another institution 404.
class TeacherTrainingTest extends TestCase
{
    use RefreshDatabase;

    public function test_programmes_enrolment_completion_self_report_and_report(): void
    {
        Queue::fake();
        Storage::fake('private');
        $this->travelTo('2026-12-02 10:00:00');
        $i = $this->makeInstitution('cpd1', 'school');
        $i->forceFill(['enabled_modules' => null])->save();
        $admin = $this->makeUser($i, 'admin');
        $host = $this->hostOf($i);
        $teacher = function (string $name) use ($i) {
            $u = User::create(['institution_id' => $i->id, 'name' => $name, 'email' => strtolower($name) . '@example.test', 'password' => 'Secret@1234', 'role' => 'teacher', 'is_active' => true]);
            $u->forceFill(['must_change_password' => false])->save();
            return [$u, Tenancy::as($i, fn () => Teacher::create(['user_id' => $u->id, 'employee_id' => 'T-' . $name, 'status' => 'active']))];
        };
        [$rinaUser, $rina] = $teacher('Rina');
        [$kamalUser, $kamal] = $teacher('Kamal');

        $this->api('POST', $host, 'training-programs', $admin, ['title' => 'X', 'start_date' => '2026-11-10', 'end_date' => '2026-11-09'])->assertStatus(422)->assertJsonValidationErrors('end_date');
        $this->api('POST', $host, 'training-programs', $admin, ['title' => 'X', 'start_date' => '2026-11-10', 'end_date' => '2026-11-10', 'cost' => '12.345'])->assertStatus(422)->assertJsonValidationErrors('cost');
        $p = $this->api('POST', $host, 'training-programs', $admin, ['title' => 'ICT in Classroom', 'provider' => 'NAEM', 'type' => 'workshop', 'start_date' => '2026-11-10',
            'end_date' => '2026-11-12', 'duration_hours' => 18, 'venue' => 'Dhaka', 'cost' => '1500.50', 'funded_by' => 'institution'])->assertCreated()->json('data');
        $this->assertSame('1500.50', $p['cost']);
        $this->assertSame(0, Tenancy::as($i, fn () => \App\Models\Expense::count()), 'the cost is recorded only');

        // enrol many at once; once each; one in-app notice each
        $this->api('POST', $host, "training-programs/{$p['id']}/enroll", $admin, ['teacher_ids' => [$rina->id, 999999]])->assertStatus(422);
        $this->api('POST', $host, "training-programs/{$p['id']}/enroll", $admin, ['teacher_ids' => [$rina->id, $kamal->id]])->assertOk()->assertJsonPath('data.enrolled', 2);
        $this->api('POST', $host, "training-programs/{$p['id']}/enroll", $admin, ['teacher_ids' => [$rina->id]])->assertOk()->assertJsonPath('data.enrolled', 0);
        $this->assertSame(1, $rinaUser->notifications()->count());
        $this->assertSame(1, $kamalUser->notifications()->count());
        $this->assertSame([2, 0], array_values(array_map(fn ($r) => [$r['planned_count'], $r['completed_count']], $this->api('GET', $host, 'training-programs', $admin)->assertOk()->json('data')))[0]);

        // complete with the programme's hours and a certificate; cancel the other; nothing deleted
        $done = $this->api('PATCH', $host, "training-programs/{$p['id']}/complete", $admin, ['teacher_id' => $rina->id, 'certificate' => UploadedFile::fake()->create('c.pdf', 50, 'application/pdf')])
            ->assertOk()->json('data');
        $this->assertSame(['completed', '2026-11-12', 18, true], [$done['status'], $done['completed_date'], $done['duration_hours'], $done['has_certificate']]);
        Storage::disk('private')->assertExists(Tenancy::as($i, fn () => TeacherTraining::find($done['id'])->certificate_path));
        $this->api('PATCH', $host, "training-programs/{$p['id']}/complete", $admin, ['teacher_id' => $rina->id])->assertStatus(422);
        $kamalRow = collect($this->api('GET', $host, "training-programs/{$p['id']}", $admin)->assertOk()->json('data.trainings'))->firstWhere('teacher_id', $kamal->id);
        $this->api('PATCH', $host, "teacher-trainings/{$kamalRow['id']}/cancel", $admin)->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->api('PATCH', $host, "teacher-trainings/{$kamalRow['id']}/cancel", $admin)->assertStatus(422);
        $this->assertSame(2, Tenancy::as($i, fn () => TeacherTraining::count()));

        // the teacher: own list, self-reported training, total hours
        $this->api('POST', $host, 'teacher/trainings', $rinaUser, ['title' => 'Online Bangla course', 'type' => 'online', 'completed_date' => '2026-12-05', 'duration_hours' => 4])->assertStatus(422);
        $self = $this->api('POST', $host, 'teacher/trainings', $rinaUser, ['title' => 'Online Bangla course', 'type' => 'online', 'completed_date' => '2026-11-20', 'duration_hours' => 4])
            ->assertCreated()->json('data');
        $this->assertTrue($self['self_reported']);
        $mine = $this->api('GET', $host, 'teacher/trainings', $rinaUser)->assertOk()->json('data');
        $this->assertSame([22, 2], [$mine['total_hours'], $mine['completed_count']]);
        $this->assertSame(0, $this->api('GET', $host, 'teacher/trainings', $kamalUser)->json('data.total_hours'));

        // the admin corrects the self-reported entry
        $this->api('PUT', $host, "teacher-trainings/{$self['id']}", $admin, ['duration_hours' => 6])->assertOk()->assertJsonPath('data.duration_hours', 6);
        $this->assertSame(24, $this->api('GET', $host, "teachers/{$rina->id}/trainings", $admin)->assertOk()->json('data.total_hours'));

        // the report per teacher for a date range
        $rep = $this->api('GET', $host, 'hr/cpd-report', $admin, ['from' => '2026-11-01', 'to' => '2026-11-30'])->assertOk()->json('data');
        $this->assertSame([['Rina', 2, 24], ['Kamal', 0, 0]], array_map(fn ($r) => [$r['name'], $r['trainings'], $r['hours']], $rep['teachers']));
        $this->assertSame(1, $this->api('GET', $host, 'hr/cpd-report', $admin, ['from' => '2026-11-15', 'to' => '2026-11-30'])->json('data.total_trainings'));
        $this->api('GET', $host, 'hr/cpd-report', $admin, ['from' => '2025-01-01', 'to' => '2026-11-30'])->assertStatus(422);

        // a teacher cannot keep programmes; staff keys
        $this->api('GET', $host, 'training-programs', $rinaUser)->assertForbidden();
        $i->forceFill(['staff_department_mode' => 'department'])->save();
        $staff = function (string $name, array $keys) use ($i, $admin) {
            $u = User::create(['institution_id' => $i->id, 'name' => $name, 'email' => strtolower($name) . '@example.test', 'password' => 'Secret@1234', 'role' => 'institution_staff', 'is_active' => true]);
            $u->forceFill(['must_change_password' => false])->save();
            $dep = Tenancy::as($i, function () use ($u, $name, $keys, $admin) {
                $svc = app(\App\Services\DepartmentService::class);
                $dep = $svc->create($admin, ['name' => "Dept {$name}"]);
                $m = $svc->addMember($admin, $dep->id, ['user_id' => $u->id]);
                $svc->assignDuties($admin, $m->id, ['duty_ids' => [$svc->createDuty($admin, $dep->id, ['code' => strtoupper($name), 'name' => $name, 'permission_keys' => $keys])->id]]);
                return $dep->id;
            });
            return [$u, $dep];
        };
        $as = function (User $u, int $dep, string $method, string $path, array $body = []) use ($host) {
            $this->app['auth']->forgetGuards();
            return $this->json($method, "http://{$host}/api/v1/{$path}", $body, ['Authorization' => 'Bearer ' . $u->createToken('t')->plainTextToken, 'X-Department-Id' => (string) $dep]);
        };
        [$reader, $rd] = $staff('CpdReader', ['staff.cpd.read']);
        [$keeper, $kd] = $staff('CpdKeeper', ['staff.cpd.manage']);
        $as($reader, $rd, 'GET', 'hr/cpd-report', ['from' => '2026-11-01', 'to' => '2026-11-30'])->assertOk();
        $as($reader, $rd, 'POST', 'training-programs', ['title' => 'Y', 'start_date' => '2026-12-10', 'end_date' => '2026-12-10'])->assertForbidden();
        $as($keeper, $kd, 'POST', 'training-programs', ['title' => 'Y', 'start_date' => '2026-12-10', 'end_date' => '2026-12-10'])->assertCreated();

        // another institution; coaching without the module
        $j = $this->makeInstitution('cpd2', 'school');
        $this->api('GET', $this->hostOf($j), "training-programs/{$p['id']}", $this->makeUser($j, 'admin'))->assertNotFound();
        $c = $this->makeInstitution('cpdc', 'coaching');
        $this->api('GET', $this->hostOf($c), 'training-programs', $this->makeUser($c, 'admin'))->assertForbidden();
        $this->assertSame(2, Tenancy::as($i, fn () => TrainingProgram::count()));
    }
}
