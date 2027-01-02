<?php

namespace Tests\Feature\Exams;

use App\Models\AcademicGroup;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D341 EXF.2: one exam per class; each exam subject carries its departments (none = common to all) for the department folders
class ExamDepartmentFoldersTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_subjects_carry_their_departments(): void
    {
        $s = $this->school('exf2');
        [$sci, $hum] = Tenancy::as($s['i'], function () use ($s) {
            [$sci, $hum] = [AcademicGroup::create(['name' => 'Science', 'sort_order' => 1]), AcademicGroup::create(['name' => 'Humanities', 'sort_order' => 2])];
            $s['physics']->syncGroups([$sci->id]);
            return [$sci, $hum];
        });
        $exam = $this->exam($s, 'Half yearly');
        $rows = collect($this->api('GET', $s['host'], "exams/{$exam}/subjects", $s['admin'])->assertOk()->json('data'))->keyBy('subject_id');
        $this->assertSame([], $rows[$s['bangla']->id]['groups'], 'a common subject has no department');
        $this->assertSame([['id' => $sci->id, 'name' => 'Science', 'sort_order' => 1]], $rows[$s['physics']->id]['groups']);
        $this->assertNotContains($hum->id, collect($rows)->flatMap(fn ($r) => collect($r['groups'])->pluck('id'))->all(), 'only departments in use');
    }
}
