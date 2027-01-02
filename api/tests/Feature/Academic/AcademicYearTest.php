<?php

namespace Tests\Feature\Academic;

use App\Models\{AcademicYear, Batch, Program};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D300 (1) AY.1: sections belong to an academic year; everyone who sees sections lists the years; the principal adds the next one
class AcademicYearTest extends TestCase
{
    use RefreshDatabase;

    public function test_years_next_year_and_sections_by_year(): void
    {
        Queue::fake();
        $i = $this->makeInstitution('ayschool', 'school');
        $admin = $this->makeUser($i, 'admin');
        $teacher = $this->makeUser($i, 'teacher');
        $host = $this->hostOf($i);

        // no year yet: next is refused
        $this->api('POST', $host, 'academic/years/next', $admin)->assertStatus(422)->assertJsonPath('error', 'no_academic_year');
        $y26 = Tenancy::as($i, fn () => AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]));

        $this->api('POST', $host, 'academic/years/next', $teacher)->assertForbidden();
        $next = $this->api('POST', $host, 'academic/years/next', $admin)->assertCreated()->json('data');
        $this->assertSame(['2027', '2027-01-01', '2027-12-31', false], [$next['name'], $next['start_date'], $next['end_date'], $next['is_current']]);
        $this->api('POST', $host, 'academic/years/next', $admin)->assertCreated()->assertJsonPath('data.name', '2028');
        $this->assertSame(['2028', '2027', '2026'], $this->api('GET', $host, 'academic/years', $teacher)->assertOk()->json('data.*.name'));

        // a new section goes into the current year unless a year is chosen; the same name may come back next year, not twice a year
        $six = $this->api('POST', $host, 'programs', $admin, ['name' => '৬ষ্ঠ', 'numeric_name' => 6])->assertCreated()->json('data.id');
        $a26 = $this->api('POST', $host, 'batches', $admin, ['program_id' => $six, 'name' => 'ক'])->assertCreated()->json('data');
        $this->assertSame($y26->id, $a26['academic_year_id']);
        $this->api('POST', $host, 'batches', $admin, ['program_id' => $six, 'name' => 'ক'])->assertStatus(422);
        $a27 = $this->api('POST', $host, 'batches', $admin, ['program_id' => $six, 'name' => 'ক', 'academic_year_id' => $next['id']])->assertCreated()->json('data');

        $this->assertSame([$a27['id']], $this->api('GET', $host, "batches?academic_year_id={$next['id']}", $admin)->json('data.*.id'));
        $this->assertSame('2026', $this->api('GET', $host, "batches?academic_year_id={$y26->id}", $admin)->json('data.0.academic_year.name'));
        $this->assertCount(2, $this->api('GET', $host, 'batches', $admin)->json('data'), 'no filter: every year');
        $this->api('GET', $host, 'batches?academic_year_id=x', $admin)->assertStatus(422);
    }

    public function test_the_migration_places_old_sections_in_the_current_year(): void
    {
        Queue::fake();
        $school = $this->makeInstitution('aymig', 'school');
        $coach = $this->makeInstitution('aycoach', 'coaching');
        [$sb, $cb] = [Tenancy::as($school, fn () => Batch::create(['program_id' => Program::create(['name' => '৭ম'])->id, 'name' => 'ক'])),
            Tenancy::as($coach, fn () => Batch::create(['program_id' => Program::create(['name' => 'HSC'])->id, 'name' => 'Math']))];
        $this->assertNull($sb->academic_year_id);

        (require database_path('migrations/2027_01_05_000001_place_sections_in_academic_years.php'))->up();

        $year = Tenancy::as($school, fn () => AcademicYear::where('is_current', true)->first());
        $this->assertSame(now()->format('Y'), $year->name);
        $this->assertSame($year->id, Tenancy::as($school, fn () => $sb->fresh()->academic_year_id));
        $this->assertNull(Tenancy::as($coach, fn () => $cb->fresh()->academic_year_id), 'coaching batches keep no year');
        $this->assertSame(0, Tenancy::as($coach, fn () => AcademicYear::count()));
    }
}
