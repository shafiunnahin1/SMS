<?php

namespace Tests\Feature\Academic;

use App\Models\{AcademicGroup, AcademicYear, Program, RollSetup, Student, YearStudent};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D351 RPG.1: rolls are unique per class + group + year. Science keeps 1-2 while Business Studies takes 1-2 too; a duplicate
// inside one group is refused with roll_taken; the setup of one group never touches the other group or the whole-class setup.
class RollPerGroupTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_group_has_its_own_rolls_and_a_duplicate_in_one_group_is_refused(): void
    {
        Queue::fake();
        $this->travelTo('2026-12-19 10:00:00');
        $i = $this->makeInstitution('rpg', 'school');
        $admin = $this->makeUser($i, 'admin');
        $host = $this->hostOf($i);
        $s = Tenancy::as($i, function () {
            app(\App\Services\Academic\AcademicGroupService::class)->ensureDefaults();
            $g = AcademicGroup::pluck('id', 'code');
            $y = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31']);
            $p = Program::create(['name' => '১০ম', 'numeric_name' => 10, 'has_groups' => true]);
            $place = function ($code, $group) use ($y, $p) {
                $st = Student::create(['student_id' => $code, 'guardian_phone' => '0171' . random_int(1000000, 9999999)]);
                return YearStudent::create(['academic_year_id' => $y->id, 'program_id' => $p->id, 'group_id' => $group, 'student_id' => $st->id,
                    'source' => 'admission', 'status' => 'confirmed', 'admitted_at' => '2026-12-01'])->id;
            };
            return ['y' => $y, 'p' => $p, 'sci' => $g['science'], 'bus' => $g['business'],
                'places' => ['S1' => $place('S1', $g['science']), 'S2' => $place('S2', $g['science']), 'B1' => $place('B1', $g['business']), 'B2' => $place('B2', $g['business'])]];
        });
        $url = "academic/years/{$s['y']->id}/roll-setup";
        $sci = ['program_id' => $s['p']->id, 'group_id' => $s['sci']];
        $bus = ['program_id' => $s['p']->id, 'group_id' => $s['bus']];
        $pl = $s['places'];

        // the page for one group lists only that group's students
        $res = $this->api('GET', $host, $url . '?' . http_build_query($bus), $admin)->assertOk()->assertJsonPath('data.group_id', $s['bus']);
        $this->assertEqualsCanonicalizing(['B1', 'B2'], array_column(array_column($res->json('data.rows'), 'student'), 'student_id'));

        // Science 1, 2 saved by hand; Business 1, 2 too - the same numbers in another group are fine
        $this->api('POST', $host, "$url/manual", $admin, $sci + ['rows' => [['id' => $pl['S1'], 'roll_no' => 1], ['id' => $pl['S2'], 'roll_no' => 2]]])->assertOk();
        $this->api('POST', $host, "$url/manual", $admin, $bus + ['rows' => [['id' => $pl['B1'], 'roll_no' => 1], ['id' => $pl['B2'], 'roll_no' => 2]]])->assertOk();
        $this->assertSame([1, 2, 1, 2], Tenancy::as($i, fn () => array_map(fn ($id) => YearStudent::find($id)->roll_no, array_values($pl))));

        // a duplicate inside one group is refused with a clear error and nothing changes
        $this->api('POST', $host, "$url/manual", $admin, $bus + ['rows' => [['id' => $pl['B2'], 'roll_no' => 1]]])->assertStatus(422)->assertJsonPath('error', 'roll_taken');
        $this->assertSame(2, Tenancy::as($i, fn () => YearStudent::find($pl['B2'])->roll_no));
        // another group's place cannot be edited from this group's page
        $this->api('POST', $host, "$url/manual", $admin, $bus + ['rows' => [['id' => $pl['S1'], 'roll_no' => 5]]])->assertStatus(422)->assertJsonPath('error', 'roll_place_unknown');

        // a setup and a lock per group: locking Business leaves Science open
        Tenancy::as($i, fn () => RollSetup::create(['academic_year_id' => $s['y']->id, 'program_id' => $s['p']->id, 'academic_group_id' => $s['bus'], 'weights' => [], 'applied_at' => now()]));
        Tenancy::as($i, fn () => RollSetup::create(['academic_year_id' => $s['y']->id, 'program_id' => $s['p']->id, 'academic_group_id' => $s['sci'], 'weights' => [], 'applied_at' => now()]));
        Tenancy::as($i, fn () => RollSetup::create(['academic_year_id' => $s['y']->id, 'program_id' => $s['p']->id, 'weights' => [], 'applied_at' => now()]));   // the whole class, as before
        $this->api('POST', $host, "$url/lock", $admin, $bus)->assertOk();
        $this->api('POST', $host, "$url/manual", $admin, $bus + ['rows' => [['id' => $pl['B2'], 'roll_no' => 3]]])->assertStatus(422)->assertJsonPath('error', 'roll_setup_locked');
        $this->api('POST', $host, "$url/manual", $admin, $sci + ['rows' => [['id' => $pl['S2'], 'roll_no' => 3]]])->assertOk();
        $this->assertSame(3, Tenancy::as($i, fn () => RollSetup::where('program_id', $s['p']->id)->count()));
        $this->assertNull(Tenancy::as($i, fn () => RollSetup::whereNull('academic_group_id')->value('locked_at')));

        // D351 follow-up: one group's roll list and publish (Business is not blocked by Science and vice versa)
        $this->assertSame(['B1', 'B2'], array_column(array_column($this->api('GET', $host, "academic/years/{$s['y']->id}/roll-list?" . http_build_query($bus), $admin)->assertOk()->json('data'), 'student'), 'student_id'));
        $this->api('POST', $host, "academic/years/{$s['y']->id}/roll-list/publish", $admin, $bus)->assertOk()->assertJsonPath('data.students', 2);
        Tenancy::as($i, fn () => YearStudent::whereKey($pl['S1'])->update(['roll_no' => null]));
        $this->api('POST', $host, "academic/years/{$s['y']->id}/roll-list/publish", $admin, $sci)->assertStatus(422)->assertJsonPath('error', 'roll_not_set');
        $this->api('POST', $host, "academic/years/{$s['y']->id}/roll-list/publish", $admin, $bus)->assertOk();
    }
}
