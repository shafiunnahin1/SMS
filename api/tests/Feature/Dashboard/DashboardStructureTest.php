<?php

namespace Tests\Feature\Dashboard;

use App\Models\{Batch, Enrollment, Program};
use App\Services\StudentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D253 DSH.1: the admin dashboard keeps class, section, group and institution branch apart - classes (active programs),
// sections (upcoming/running batches), groups (active students per science/humanities/business, null without groups) and
// branches (only a head office with multi_branch on, null otherwise). Every number stays inside the tenant.
class DashboardStructureTest extends TestCase
{
    use RefreshDatabase;

    private function student($i, Program $p, Batch $b, string $name, string $phone, string $status = 'active'): void
    {
        Tenancy::as($i, function () use ($p, $b, $name, $phone, $status) {
            $s = app(StudentService::class)->create(['name' => $name, 'guardian_phone' => $phone], null, []);
            Enrollment::create(['student_id' => $s->id, 'program_id' => $p->id, 'batch_id' => $b->id, 'is_primary' => true,
                'enrolled_at' => '2026-01-01', 'status' => $status]);
        });
    }

    public function test_classes_sections_groups_and_branches_are_separate(): void
    {
        $head = $this->makeInstitution('dsh-hq', 'school');
        $head->forceFill(['is_head_office' => true])->save();
        foreach (['dsh-b1', 'dsh-b2', 'dsh-b3'] as $slug) {
            $this->makeInstitution($slug, 'school')->forceFill(['parent_institution_id' => $head->id])->save();
        }
        $other = $this->makeInstitution('dsh-other', 'school');
        $admin = $this->makeUser($head, 'admin');

        [$six, $nine, $ten] = Tenancy::as($head, fn () => [
            Program::create(['name' => 'Class 6']),
            Program::create(['name' => 'Class 9', 'group_name' => 'science']),
            Program::create(['name' => 'Class 10', 'group_name' => 'humanities']),
        ]);
        Tenancy::as($head, function () {
            Program::create(['name' => 'Old class', 'is_active' => false, 'group_name' => 'business']);
        });
        [$a, $b] = Tenancy::as($head, fn () => [
            Batch::create(['program_id' => $six->id, 'name' => 'A']),
            Batch::create(['program_id' => $nine->id, 'name' => 'A', 'status' => 'upcoming']),
        ]);
        $c = Tenancy::as($head, fn () => Batch::create(['program_id' => $ten->id, 'name' => 'A']));
        Tenancy::as($head, fn () => Batch::create(['program_id' => $ten->id, 'name' => 'B', 'status' => 'completed']));
        $this->student($head, $six, $a, 'S1', '01711000101');
        $this->student($head, $nine, $b, 'S2', '01711000102');
        $this->student($head, $nine, $b, 'S3', '01711000103');
        $this->student($head, $ten, $c, 'S4', '01711000104');
        $this->student($head, $ten, $c, 'S5', '01711000105', 'dropped');
        Tenancy::as($other, function () {
            $p = Program::create(['name' => 'Class 9', 'group_name' => 'science']);
            Batch::create(['program_id' => $p->id, 'name' => 'A']);
        });

        $d = $this->api('GET', $this->hostOf($head), 'admin/dashboard', $admin)->assertOk()->json('data');
        $this->assertSame(3, $d['programs'], 'active classes only');
        $this->assertSame(3, $d['batches'], 'upcoming and running sections, not the completed one');
        $this->assertSame(3, $d['attendance_today']['batches_total']);
        $this->assertSame(['science' => 2, 'humanities' => 1, 'business' => 0], $d['groups'], 'active enrollments only');
        $this->assertSame(3, $d['branches'], 'institution branches, not sections');

        // multi_branch off: no branch card
        $head->forceFill(['enabled_modules' => ['multi_branch' => false]])->save();
        $this->assertNull($this->api('GET', $this->hostOf($head), 'admin/dashboard', $admin)->json('data.branches'));
    }

    public function test_no_group_or_branch_card_where_they_do_not_apply(): void
    {
        $i = $this->makeInstitution('dsh-plain', 'school');
        $admin = $this->makeUser($i, 'admin');
        Tenancy::as($i, function () {
            $p = Program::create(['name' => 'Class 5']);
            Batch::create(['program_id' => $p->id, 'name' => 'A']);
        });
        $d = $this->api('GET', $this->hostOf($i), 'admin/dashboard', $admin)->assertOk()->json('data');
        $this->assertSame([1, 1], [$d['programs'], $d['batches']]);
        $this->assertNull($d['groups'], 'no class has a group');
        $this->assertNull($d['branches'], 'not a head office with branches');

        // a branch itself never shows the branch card
        $head = $this->makeInstitution('dsh-head', 'school');
        $i->forceFill(['parent_institution_id' => $head->id])->save();
        $this->assertNull($this->api('GET', $this->hostOf($i), 'admin/dashboard', $admin)->json('data.branches'));
    }
}
