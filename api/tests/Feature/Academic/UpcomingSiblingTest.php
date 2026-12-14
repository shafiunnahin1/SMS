<?php

namespace Tests\Feature\Academic;

use App\Models\Student;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D318 UPC.1: younger siblings with a birth date / class become dashboard reminders for every institution user:
// age 4-5 = upcoming (admittable for two years), class 5 elsewhere or age 10-12 = class-6 reminder; admitting one turns it off
// and the same guardian phone links the same parent account.
class UpcomingSiblingTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_reminders_and_admitting_a_sibling(): void
    {
        $s = $this->school('upc');
        $h = $s['host'];
        $dob = fn (int $years, int $days = 10) => today()->subYears($years)->subDays($days)->toDateString();
        $young = [
            ['name' => 'Four', 'dob' => $dob(4)],                                  // upcoming
            ['name' => 'Five', 'dob' => $dob(5)],                                  // upcoming (second year)
            ['name' => 'Six', 'dob' => $dob(6)],                                   // past the two years
            ['name' => 'Three', 'dob' => $dob(3)],                                 // too young
            ['name' => 'Eleven', 'dob' => $dob(11)],                               // class-6 by age
            ['name' => 'InFive', 'class' => '৫', 'institution' => 'Other school'],  // class-6 by class
        ];
        $this->api('POST', $h, 'students', $s['admin'], ['name' => 'Elder', 'gender' => 'male', 'religion' => 'islam', 'batch_id' => $s['a']->id,
            'siblings' => ['younger' => [['name' => 'Bad', 'dob' => today()->addDay()->toDateString()]]]])->assertStatus(422)->assertJsonValidationErrors(['siblings.younger.0.dob']);
        $elder = $this->api('POST', $h, 'students', $s['admin'], ['name' => 'Elder', 'gender' => 'male', 'religion' => 'islam', 'batch_id' => $s['a']->id,
            'guardian_phone' => '01711000111', 'father_name' => 'Karim', 'siblings' => ['elder' => [], 'younger' => $young]])->assertCreated()->json('data.id');

        $rows = $this->api('GET', $h, 'students/upcoming-siblings', $s['karimUser'])->assertOk()->json('data');   // a teacher sees them
        $this->assertSame([['Four', 'upcoming'], ['Five', 'upcoming'], ['Eleven', 'class6'], ['InFive', 'class6']], array_map(fn ($r) => [$r['name'], $r['kind']], $rows));
        $this->assertSame(['Four', '01711000111', 'Karim'], [$rows[0]['prefill']['name'], $rows[0]['prefill']['guardian_phone'], $rows[0]['prefill']['father_name']]);
        $this->assertSame([$elder, 0, 4], [$rows[0]['elder_id'], $rows[0]['index'], $rows[0]['age']]);

        $new = $this->api('POST', $h, 'students', $s['admin'], ['name' => 'Four', 'gender' => 'female', 'religion' => 'islam', 'batch_id' => $s['a']->id,
            'guardian_phone' => '01711000111', 'sibling_of' => $elder, 'sibling_index' => 0])->assertCreated()->json('data.id');
        $names = array_column($this->api('GET', $h, 'students/upcoming-siblings', $s['admin'])->assertOk()->json('data'), 'name');
        $this->assertSame(['Five', 'Eleven', 'InFive'], $names);
        Tenancy::as($s['i'], function () use ($elder, $new) {
            $this->assertSame($new, Student::find($elder)->siblings['younger'][0]['admitted_student_id']);
            $this->assertSame(Student::find($elder)->primaryParent()->id, Student::find($new)->primaryParent()->id);
        });
        $this->api('POST', $h, 'students', $s['admin'], ['name' => 'X', 'gender' => 'male', 'religion' => 'islam', 'sibling_of' => $elder])
            ->assertStatus(422)->assertJsonValidationErrors(['sibling_index']);
    }
}
