<?php

namespace Tests\Feature\Academic;

use App\Models\Student;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D315 SF.1: gender and religion required (the guardian phone stays optional when the institution admits - D274, owner 2026-12-13);
// Bangla digits saved as English digits; "permanent address is the same" copies the present address; old students get gender and
// religion on their next form save; the list counts who still misses them.
class StudentFormRulesTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_admission_rules_digits_and_address_copy(): void
    {
        $s = $this->school('sform');
        $h = $s['host'];
        $base = ['name' => 'Rahim', 'batch_id' => $s['a']->id];
        $this->api('POST', $h, 'students', $s['admin'], $base)->assertStatus(422)->assertJsonValidationErrors(['gender', 'religion'])
            ->assertJsonMissingValidationErrors(['guardian_phone']);
        $this->api('POST', $h, 'students', $s['admin'], $base + ['gender' => 'x', 'religion' => 'Islam'])->assertStatus(422)->assertJsonValidationErrors(['gender', 'religion']);
        $id = $this->api('POST', $h, 'students', $s['admin'], $base + ['gender' => 'male', 'religion' => 'islam', 'guardian_phone' => '০১৭১১০০০০৯৯', 'roll_no' => '১২'])
            ->assertCreated()->json('data.id');
        Tenancy::as($s['i'], function () use ($id) {
            $st = Student::find($id);
            $this->assertSame('01711000099', $st->guardian_phone);
        });
        $this->api('POST', $h, 'students', $s['admin'], $base + ['gender' => 'female', 'religion' => 'hindu'])->assertCreated();   // no phone: D274

        // the form save: digits and the address copy
        $present = ['house' => '১২', 'area' => 'Mirpur', 'district' => 'Dhaka'];
        $this->api('PUT', $h, "students/{$id}", $s['admin'], ['name' => 'Rahim', 'father_phone' => '০১৮১১২২২৩৩৩', 'father_monthly_income' => '১৫০০০.৫০',
            'siblings_total' => '২', 'board_reg_no' => '১২৩৪', 'present_address' => $present, 'permanent_same' => true])->assertOk();
        Tenancy::as($s['i'], function () use ($id, $present) {
            $st = Student::find($id);
            $this->assertSame(['01811222333', '15000.50', 2, '1234'], [$st->father_phone, (string) $st->father_monthly_income, (int) $st->siblings_total, $st->board_reg_no]);
            $this->assertEquals($present, $st->present_address);
            $this->assertEquals($st->present_address, $st->permanent_address, 'the permanent address is a copy');
        });
        $this->api('PUT', $h, "students/{$id}", $s['admin'], ['name' => 'Rahim', 'present_address' => ['area' => 'Uttara'], 'permanent_same' => false])->assertOk();
        Tenancy::as($s['i'], fn () => $this->assertSame('Mirpur', Student::find($id)->permanent_address['area'], 'unticked: the permanent address stays'));
    }

    public function test_old_students_get_gender_and_religion_on_their_next_form_save(): void
    {
        $s = $this->school('sform2');
        $h = $s['host'];
        $old = $s['mine']->id;   // made without gender or religion
        $list = $this->api('GET', $h, 'students', $s['admin'])->assertOk();
        $this->assertSame(3, $list->json('missing_required'));

        $this->api('PUT', $h, "students/{$old}", $s['admin'], ['status' => 'active'])->assertOk();   // a status switch is not a form save
        $this->api('PUT', $h, "students/{$old}", $s['admin'], ['name' => 'Mine'])->assertStatus(422)->assertJsonValidationErrors(['gender', 'religion']);
        $this->api('PUT', $h, "students/{$old}", $s['admin'], ['name' => 'Mine', 'gender' => 'female', 'religion' => 'islam'])->assertOk();
        $this->assertSame(2, $this->api('GET', $h, 'students', $s['admin'])->json('missing_required'));
        // once given, never emptied
        $this->api('PUT', $h, "students/{$old}", $s['admin'], ['name' => 'Mine', 'gender' => null])->assertStatus(422)->assertJsonValidationErrors(['gender']);
        $this->api('PUT', $h, "students/{$old}", $s['admin'], ['name' => 'Mine'])->assertOk();
    }
}
