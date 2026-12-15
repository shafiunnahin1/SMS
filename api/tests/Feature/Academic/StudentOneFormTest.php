<?php

namespace Tests\Feature\Academic;

use App\Models\Student;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D315 SF.2: the one form sends the whole admission form at admission too (the D294 fields, all optional, type-checked);
// a ticked "permanent address is the same" copies the present address, and Bangla digits are kept as English digits.
class StudentOneFormTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_admission_takes_the_whole_form(): void
    {
        $s = $this->school('oneform');
        $h = $s['host'];
        $base = ['name' => 'Rahim', 'gender' => 'male', 'religion' => 'islam', 'batch_id' => $s['a']->id];
        $this->api('POST', $h, 'students', $s['admin'], $base + ['father_phone' => '123', 'present_address' => ['planet' => 'x']])
            ->assertStatus(422)->assertJsonValidationErrors(['father_phone', 'present_address']);
        $id = $this->api('POST', $h, 'students', $s['admin'], $base + ['name_en' => 'Rahim', 'blood_group' => 'B+', 'nationality' => 'Bangladeshi',
            'father_name_en' => 'Karim', 'father_monthly_income' => '১৫০০০', 'study_group' => 'science', 'guardian_type' => 'father',
            'present_address' => ['village' => 'Rampur', 'district' => 'Khulna'], 'permanent_same' => true,
            'siblings' => ['elder' => [['name' => 'Rina', 'detail' => 'Class 9']], 'younger' => []]])->assertCreated()->json('data.id');
        Tenancy::as($s['i'], function () use ($id) {
            $st = Student::find($id);
            $this->assertSame(['Rahim', 'B+', 'Bangladeshi', 'Karim', '15000.00', 'science', 'father'],
                [$st->name_en, $st->blood_group, $st->nationality, $st->father_name_en, (string) $st->father_monthly_income, $st->study_group, $st->guardian_type]);
            $this->assertSame(['village' => 'Rampur', 'district' => 'Khulna'], $st->present_address);
            $this->assertSame($st->present_address, $st->permanent_address);
            $this->assertSame('Rina', $st->siblings['elder'][0]['name']);
        });
    }

    /** owner 2026-12-13: the upazila / district a new admission starts with, kept in the general settings (admin only) */
    public function test_the_home_area_setting(): void
    {
        $s = $this->school('oneform2');
        $h = $s['host'];
        $this->api('PUT', $h, 'admin/settings/general', $s['admin'], ['location' => ['upazila' => 'বাঞ্ছারামপুর', 'district' => 'ব্রাহ্মণবাড়িয়া']])->assertOk()
            ->assertJsonPath('data.location.upazila', 'বাঞ্ছারামপুর');
        $this->api('GET', $h, 'admin/settings/general', $s['admin'])->assertOk()->assertJsonPath('data.location.district', 'ব্রাহ্মণবাড়িয়া');
        // D336 LOC.1: the union is kept too; an unknown key is still refused
        $this->api('PUT', $h, 'admin/settings/general', $s['admin'], ['location' => ['union' => 'Test Union', 'upazila' => 'বাঞ্ছারামপুর', 'district' => 'ব্রাহ্মণবাড়িয়া']])->assertOk()->assertJsonPath('data.location.union', 'Test Union');
        $this->api('PUT', $h, 'admin/settings/general', $s['admin'], ['location' => ['village' => 'x']])->assertStatus(422);
        // whoever admits gets it with the signed-in user (GET /auth/me); /bootstrap's allow list does not change
        $this->api('GET', $h, 'auth/me', $s['admin'])->assertOk()->assertJsonPath('data.user.institution_location.upazila', 'বাঞ্ছারামপুর');
        $this->api('GET', $h, 'auth/me', $s['admin'])->assertOk()->assertJsonPath('data.user.institution_location.union', 'Test Union');   // D336
        $this->api('GET', $h, 'auth/me', $s['karimUser'])->assertOk()->assertJsonPath('data.user.institution_location.district', 'ব্রাহ্মণবাড়িয়া');
        $this->assertArrayNotHasKey('location', $this->api('GET', $h, 'bootstrap')->json('data.settings'));
    }
}
