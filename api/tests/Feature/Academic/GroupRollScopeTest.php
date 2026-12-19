<?php

namespace Tests\Feature\Academic;

use App\Models\{AcademicGroup, Batch, Program, Student};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D296 GRP.5: rolls per section by default; 'one roll sequence across a group' makes every section of the group share one sequence
class GroupRollScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_section_by_default_and_group_wide_when_chosen(): void
    {
        Queue::fake();
        $i = $this->makeInstitution('grs', 'school');
        $admin = $this->makeUser($i, 'admin');
        $host = $this->hostOf($i);
        [$a, $b, $hum] = Tenancy::as($i, function () {
            app(\App\Services\Academic\AcademicGroupService::class)->ensureDefaults();
            $g = AcademicGroup::pluck('id', 'code');
            $p = Program::create(['name' => '১০ম', 'numeric_name' => 10, 'has_groups' => true]);
            return [Batch::create(['program_id' => $p->id, 'group_id' => $g['science'], 'name' => 'A']),
                Batch::create(['program_id' => $p->id, 'group_id' => $g['science'], 'name' => 'B']),
                Batch::create(['program_id' => $p->id, 'group_id' => $g['humanities'], 'name' => ''])];
        });
        $admit = fn ($batch, $extra = []) => $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'S' . uniqid(), 'batch_id' => $batch->id] + $extra);
        $roll = fn ($res) => Tenancy::as($i, fn () => Student::find($res->assertCreated()->json('data.id'))->roll_no);

        $this->assertSame(1, $roll($admit($a)));
        $this->assertSame(1, $roll($admit($b)), 'default: each section starts at 1');
        $this->assertSame('section', $this->api('GET', $host, 'admin/settings/general', $admin)->assertOk()->json('data.roll_scope'));

        $this->api('PUT', $host, 'admin/settings/general', $admin, ['roll_scope' => 'group'])->assertOk()->assertJsonPath('data.roll_scope', 'group');
        $this->assertSame(2, $roll($admit($b)), 'group-wide: next after the largest roll of the group');
        $admit($a, ['roll_no' => 2])->assertStatus(422);   // roll 2 is taken in section B of the same group
        $this->assertSame(1, $roll($admit($hum)), 'another group keeps its own sequence');
        $this->api('PUT', $host, 'admin/settings/general', $admin, ['roll_scope' => 'class'])->assertStatus(422);
    }
}
