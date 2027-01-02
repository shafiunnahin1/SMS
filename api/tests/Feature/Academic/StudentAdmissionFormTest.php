<?php

namespace Tests\Feature\Academic;

use App\Models\{Batch, Institution, Program, Student, User};
use App\Services\DepartmentService;
use App\Services\Privacy\StudentErasureService;
use App\Services\StudentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D294 SAF.1: the paper admission form on the student profile. No new field is required; a filled one is type-checked.
// Any teacher fills it for any student; staff only with staff.student.update in the selected department; erasure clears it.
class StudentAdmissionFormTest extends TestCase
{
    use RefreshDatabase;

    private function form(): array
    {
        return [
            'name_en' => 'Mehedi Hasan', 'phone' => '01711000002', 'study_group' => 'science', 'marital_status' => 'unmarried', 'nationality' => 'Bangladeshi',
            'board_results' => ['class5' => 'GPA 5.00', 'class8' => 'GPA 4.83'],
            'father_name_en' => 'Abdul Karim', 'father_phone' => '01811000003', 'father_occupation' => 'Teacher', 'father_monthly_income' => '25000',
            'mother_name_en' => 'Rokeya', 'mother_phone' => '01911000004', 'mother_occupation' => 'Homemaker', 'mother_monthly_income' => '0',
            'guardian_type' => 'other', 'guardian_name' => 'Uncle', 'guardian_relation' => 'uncle',
            'permanent_address' => ['house' => 'Mia Bari', 'village' => 'Charpara', 'union' => 'Salimganj', 'upazila' => 'Bancharampur', 'district' => 'Brahmanbaria'],
            'present_address' => ['area' => 'Hasem Market', 'upazila' => 'Bancharampur', 'district' => 'Brahmanbaria'],
            'birth_order' => 2, 'siblings_total' => 3,
            'siblings' => ['elder' => [['name' => 'Rafi', 'detail' => 'Engineer', 'institution' => 'BUET']], 'younger' => [['name' => 'Mim', 'detail' => 'Class 3', 'institution' => 'Local school']]],
            'desired_program' => 'SSC model test package',
        ];
    }

    private function setUp2(): array
    {
        $i = $this->makeInstitution('saf', 'coaching');
        $i->forceFill(['staff_department_mode' => 'department'])->save();
        $admin = $this->makeUser($i, 'admin');
        $teacher = $this->makeUser($i, 'teacher');
        $staff = $this->makeUser($i, 'institution_staff');
        $clerk = User::create(['institution_id' => $i->id, 'name' => 'Clerk', 'email' => 'clerk-saf@example.test', 'password' => 'Secret@1234', 'role' => 'institution_staff', 'is_active' => true]);
        [$student, $office, $other] = Tenancy::as($i, function () use ($admin, $staff, $clerk) {
            $s = app(DepartmentService::class);
            $office = $s->create($admin, ['name' => 'Office']);
            $m = $s->addMember($admin, $office->id, ['user_id' => $staff->id]);
            $duty = $s->createDuty($admin, $office->id, ['code' => 'PRF', 'name' => 'Profiles', 'permission_keys' => ['staff.student.update']]);
            $s->assignDuties($admin, $m->id, ['duty_ids' => [$duty->id]]);
            $other = $s->create($admin, ['name' => 'Library']);
            $s->addMember($admin, $other->id, ['user_id' => $clerk->id]);
            $p = Program::create(['name' => 'Class 9']);
            $b = Batch::create(['program_id' => $p->id, 'name' => 'A', 'status' => 'running']);
            return [app(StudentService::class)->create(['name' => 'Mehedi'], $b, []), $office, $other];
        });
        return compact('i', 'admin', 'teacher', 'staff', 'clerk', 'student', 'office', 'other');
    }

    private function asStaff(Institution $i, User $u, ?int $dep, string $path, array $body)
    {
        $this->app['auth']->forgetGuards();
        $h = ['Authorization' => 'Bearer ' . $u->createToken('saf')->plainTextToken];
        if ($dep !== null) $h['X-Department-Id'] = (string) $dep;
        return $this->json('PUT', 'http://' . $this->hostOf($i) . '/api/v1/' . $path, $body, $h);
    }

    public function test_a_teacher_saves_the_whole_form_and_every_field_comes_back(): void
    {
        $s = $this->setUp2(); $h = $this->hostOf($s['i']);
        $res = $this->api('PUT', $h, "students/{$s['student']->id}", $s['teacher'], $this->form())->assertOk();
        foreach ($this->form() as $k => $v) {
            $money = ['father_monthly_income' => '25000.00', 'mother_monthly_income' => '0.00'];   // stored and returned as 2-decimal strings
            if (isset($money[$k])) $this->assertSame($money[$k], $res->json("data.$k"));
            else $this->assertEquals($v, $res->json("data.$k"), $k);
        }
        // the admin reads the same, and the profile view shows it too (income included, owner's choice)
        $this->api('GET', $h, "students/{$s['student']->id}", $s['admin'])->assertOk()->assertJsonPath('data.father_monthly_income', '25000.00')
            ->assertJsonPath('data.present_address.area', 'Hasem Market');
        // nothing new is required: an empty change and clearing a field both pass
        $this->api('PUT', $h, "students/{$s['student']->id}", $s['teacher'], ['name_en' => null, 'siblings' => null])->assertOk()->assertJsonPath('data.name_en', null);
    }

    public function test_a_filled_field_is_type_checked(): void
    {
        $s = $this->setUp2(); $h = $this->hostOf($s['i']); $id = $s['student']->id;
        foreach ([['father_phone' => '12345'], ['phone' => 'abc'], ['mother_monthly_income' => 'many'], ['father_monthly_income' => '-5'],
                  ['father_monthly_income' => '10.555'], ['marital_status' => 'divorced'], ['guardian_type' => 'aunt'], ['birth_order' => 0],
                  ['permanent_address' => ['street' => 'x']], ['board_results' => ['hsc' => 'A']], ['siblings' => ['cousins' => []]],
                  ['siblings' => ['elder' => [['name' => 'A', 'age' => 3]]]]] as $bad) {
            $this->api('PUT', $h, "students/$id", $s['teacher'], $bad)->assertStatus(422);
        }
        Tenancy::as($s['i'], fn () => $this->assertNull(Student::find($id)->father_phone));
    }

    public function test_staff_need_the_update_key_in_the_selected_department(): void
    {
        $s = $this->setUp2(); $id = $s['student']->id;
        $this->asStaff($s['i'], $s['staff'], $s['office']->id, "students/$id", ['father_occupation' => 'Farmer', 'present_address' => ['district' => 'Cumilla']])
            ->assertOk()->assertJsonPath('data.father_occupation', 'Farmer');
        $this->asStaff($s['i'], $s['staff'], $s['office']->id, "students/$id", ['status' => 'inactive'])->assertForbidden();
        $this->asStaff($s['i'], $s['staff'], null, "students/$id", ['father_occupation' => 'X'])->assertStatus(403);
        $this->asStaff($s['i'], $s['clerk'], $s['other']->id, "students/$id", ['father_occupation' => 'X'])->assertForbidden();
        Tenancy::as($s['i'], function () use ($id) {
            $st = Student::find($id);
            $this->assertSame(['Farmer', 'active'], [$st->father_occupation, $st->status]);
            $this->assertSame(1, \App\Models\AuditLog::where('action', 'student.updated_by_staff')->count());
        });
    }

    public function test_erasure_clears_the_admission_form(): void
    {
        $s = $this->setUp2();
        $this->api('PUT', $this->hostOf($s['i']), "students/{$s['student']->id}", $s['admin'], $this->form())->assertOk();
        Tenancy::as($s['i'], function () use ($s) {
            app(StudentErasureService::class)->anonymize(Student::find($s['student']->id), $s['admin']->id);
            $st = Student::find($s['student']->id);
            foreach (\App\Support\StudentAdmissionForm::columns() as $c) $this->assertNull($st->{$c}, $c);
        });
    }
}
