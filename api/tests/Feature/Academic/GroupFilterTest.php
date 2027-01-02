<?php

namespace Tests\Feature\Academic;

use App\Models\{AcademicGroup, Batch, Program};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D296 (4): one name for a section everywhere, and the student list at class / class + group / section level
class GroupFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_counts_match_at_class_group_and_section_level_and_enrollments_carry_the_label(): void
    {
        Queue::fake();
        $i = $this->makeInstitution('gfl', 'school');
        $admin = $this->makeUser($i, 'admin');
        $host = $this->hostOf($i);
        [$p, $sciA, $sciB, $hum, $sci] = Tenancy::as($i, function () {
            app(\App\Services\Academic\AcademicGroupService::class)->ensureDefaults();
            $g = AcademicGroup::pluck('id', 'code');
            $p = Program::create(['name' => '১০ম', 'numeric_name' => 10, 'has_groups' => true]);
            return [$p, Batch::create(['program_id' => $p->id, 'group_id' => $g['science'], 'name' => 'A']),
                Batch::create(['program_id' => $p->id, 'group_id' => $g['science'], 'name' => 'B']),
                Batch::create(['program_id' => $p->id, 'group_id' => $g['humanities'], 'name' => '']), $g['science']];
        });
        foreach ([[$sciA, 2], [$sciB, 1], [$hum, 3]] as [$b, $n]) {
            for ($k = 0; $k < $n; $k++) $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => "S{$b->id}{$k}", 'batch_id' => $b->id])->assertCreated();
        }
        $count = fn (array $q) => $this->api('GET', $host, 'students?' . http_build_query($q), $admin)->assertOk()->json('meta.total');
        $this->assertSame(6, $count(['program_id' => $p->id]), 'whole class');
        $this->assertSame(3, $count(['program_id' => $p->id, 'group_id' => $sci]), 'class + group');
        $this->assertSame(2, $count(['batch_id' => $sciA->id]), 'one section');

        $sid = $this->api('GET', $host, "students?batch_id={$hum->id}", $admin)->json('data.0.id');
        $this->assertSame('১০ম — মানবিক', $this->api('GET', $host, "students/{$sid}/enrollments", $admin)->json('data.0.label'));
    }
}
