<?php

namespace Tests\Feature\Academic;

use App\Models\{AcademicYear, Batch, Program, Student, YearStudent};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D300 (6), D306 AY.4: sections of a class in a coming year only after its rolls; division by roll ranges, odd / even,
// boys / girls, or by hand; every teacher may do it; only the places change (the enrollment at the year switch).
class YearSectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_sections_after_rolls_and_every_way_to_divide(): void
    {
        Queue::fake();
        $this->travelTo('2026-11-10 10:00:00');
        $i = $this->makeInstitution('secschool', 'school');
        $teacher = $this->makeUser($i, 'teacher');
        $host = $this->hostOf($i);
        [$y27, $seven, $other, $st] = Tenancy::as($i, function () {
            $y27 = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31']);
            [$seven, $eight] = [Program::create(['name' => '৭ম']), Program::create(['name' => '৮ম'])];
            $st = [];
            foreach (range(1, 6) as $n) {
                $s = Student::create(['student_id' => "S-$n", 'guardian_phone' => "0171111111$n", 'gender' => $n <= 3 ? 'male' : 'female']);
                $st[$n] = YearStudent::create(['academic_year_id' => $y27->id, 'program_id' => $seven->id, 'student_id' => $s->id, 'source' => 'promotion', 'admitted_at' => '2026-11-01']);
            }
            $other = Batch::create(['program_id' => $eight->id, 'name' => 'ক', 'academic_year_id' => $y27->id]);
            return [$y27, $seven, $other, $st];
        });
        $base = "academic/years/{$y27->id}/sections";
        $p = ['program_id' => $seven->id];

        // no sections before the rolls are set
        $this->api('POST', $host, $base, $teacher, $p + ['names' => ['ক', 'খ']])->assertStatus(422)->assertJsonPath('error', 'roll_not_set');
        Tenancy::as($i, function () use ($st) { foreach ($st as $n => $y) $y->update(['roll_no' => $n]); });

        $res = $this->api('POST', $host, $base, $teacher, $p + ['names' => ['ক', 'খ']])->assertCreated();
        [$a, $b] = array_column($res->json('data.sections'), 'id');
        $this->assertSame(6, $res->json('data.unassigned'));
        $this->assertSame(2, Tenancy::as($i, fn () => Batch::where('academic_year_id', $y27->id)->where('program_id', $seven->id)->count()));
        $this->api('POST', $host, $base, $teacher, $p + ['names' => ['ক']])->assertStatus(422);   // the same name twice in one class and year

        $batchOf = fn () => Tenancy::as($i, fn () => YearStudent::orderBy('roll_no')->pluck('batch_id')->all());
        // roll ranges 1-4 / 5-6
        $this->api('POST', $host, "$base/divide", $teacher, $p + ['method' => 'serial', 'ranges' => [['batch_id' => $a, 'from' => 1, 'to' => 4], ['batch_id' => $b, 'from' => 5, 'to' => 6]]])
            ->assertOk()->assertJsonPath('data.unassigned', 0)->assertJsonPath('data.sections.0.students', 4);
        $this->assertSame([$a, $a, $a, $a, $b, $b], $batchOf());
        // odd / even
        $this->api('POST', $host, "$base/divide", $teacher, $p + ['method' => 'odd_even', 'odd_batch_id' => $a, 'even_batch_id' => $b])->assertOk();
        $this->assertSame([$a, $b, $a, $b, $a, $b], $batchOf());
        // boys / girls
        $this->api('POST', $host, "$base/divide", $teacher, $p + ['method' => 'gender', 'male_batch_id' => $b, 'female_batch_id' => $a])->assertOk();
        $this->assertSame([$b, $b, $b, $a, $a, $a], $batchOf());
        // a section of another class is refused
        $this->api('POST', $host, "$base/divide", $teacher, $p + ['method' => 'odd_even', 'odd_batch_id' => $a, 'even_batch_id' => $other->id])
            ->assertStatus(422)->assertJsonPath('error', 'section_not_of_class');
        // by hand: two students to the other section; not into another class's section
        $sid = Tenancy::as($i, fn () => [$st[1]->student_id, $st[2]->student_id]);
        $this->api('POST', $host, "$base/transfer", $teacher, ['student_ids' => $sid, 'batch_id' => $a])->assertOk()->assertJsonPath('data.moved', 2);
        $this->assertSame([$a, $a, $b, $a, $a, $a], $batchOf());
        $this->api('POST', $host, "$base/transfer", $teacher, ['student_ids' => $sid, 'batch_id' => $other->id])->assertStatus(422)->assertJsonPath('error', 'section_not_of_class');
        // only the places changed: nobody is enrolled yet
        $this->assertSame(0, Tenancy::as($i, fn () => \App\Models\Enrollment::count()));
        $this->api('GET', $host, "$base?program_id={$seven->id}", $this->makeUser($i, 'accountant'))->assertForbidden();
    }
}
