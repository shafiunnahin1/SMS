<?php

namespace Tests\Feature\Academic;

use App\Models\{Batch, Program};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// Owner (2026-12-10): the student list filters by class (program_id) as well as by section (batch_id), and shows both.
class StudentListFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_list_filters_by_class_and_by_section_and_names_both(): void
    {
        Queue::fake();
        $i = $this->makeInstitution('slfilter', 'school');
        $i->forceFill(['enabled_modules' => ['students' => true, 'enrollments' => true]])->save();
        $admin = $this->makeUser($i, 'admin');
        $host = $this->hostOf($i);
        [$nineSci, $nineArts, $tenA] = Tenancy::as($i, function () {
            $nine = Program::create(['name' => 'Class Nine']);
            $ten = Program::create(['name' => 'Class Ten']);
            return [Batch::create(['program_id' => $nine->id, 'name' => 'Science']), Batch::create(['program_id' => $nine->id, 'name' => 'Arts']), Batch::create(['program_id' => $ten->id, 'name' => 'A'])];
        });
        foreach ([['Fixture Sci', $nineSci], ['Fixture Arts', $nineArts], ['Fixture Ten', $tenA]] as [$name, $batch]) {
            $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => $name, 'batch_id' => $batch->id])->assertCreated();
        }

        $names = fn (string $qs) => collect($this->api('GET', $host, "students?{$qs}", $admin)->assertOk()->json('data'))->pluck('name')->sort()->values()->all();
        $this->assertSame(['Fixture Arts', 'Fixture Sci'], $names("program_id={$nineSci->program_id}"));
        $this->assertSame(['Fixture Sci'], $names("program_id={$nineSci->program_id}&batch_id={$nineSci->id}"));
        $this->assertSame([], $names("program_id={$tenA->program_id}&batch_id={$nineSci->id}"));
        $this->assertSame(['Fixture Ten'], $names("batch_id={$tenA->id}"));

        $row = collect($this->api('GET', $host, 'students', $admin)->json('data'))->firstWhere('name', 'Fixture Sci');
        $this->assertSame('Class Nine', $row['program']['name']);
        $this->assertSame('Science', $row['batch']['name']);
        $this->api('GET', $host, 'students?program_id=abc', $admin)->assertStatus(422);
    }
}
