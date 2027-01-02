<?php

namespace Tests\Feature\Exams;

use App\Models\ExamGroup;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D341 EXF.3: an exam group is main (the default, also for old groups) or continuous assessment; chosen when made, changeable later
class ExamGroupKindTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_kind_defaults_to_main_is_chosen_and_changed(): void
    {
        $s = $this->school('exf3');
        $old = Tenancy::as($s['i'], fn () => ExamGroup::create(['name' => 'Old group', 'academic_year' => 2026]));
        $this->assertSame('main', $old->fresh()->kind, 'an existing group is main');

        $main = $this->api('POST', $s['host'], 'exam-groups', $s['admin'], ['name' => 'Half yearly', 'academic_year' => 2026])->assertCreated()->json('data');
        $this->assertSame('main', $main['kind']);
        $ca = $this->api('POST', $s['host'], 'exam-groups', $s['admin'], ['name' => 'Class test', 'academic_year' => 2026, 'kind' => 'continuous'])
            ->assertCreated()->assertJsonPath('data.kind', 'continuous')->json('data');

        $this->api('PUT', $s['host'], "exam-groups/{$main['id']}", $s['admin'], ['name' => 'Half yearly', 'academic_year' => 2026, 'kind' => 'continuous'])
            ->assertOk()->assertJsonPath('data.kind', 'continuous');
        $this->api('PUT', $s['host'], "exam-groups/{$ca['id']}", $s['admin'], ['name' => 'Class test 1', 'academic_year' => 2026])
            ->assertOk()->assertJsonPath('data.kind', 'continuous');   // left out = unchanged
        $this->api('POST', $s['host'], 'exam-groups', $s['admin'], ['name' => 'X', 'academic_year' => 2026, 'kind' => 'weekly'])
            ->assertStatus(422)->assertJsonValidationErrors('kind');

        $list = $this->api('GET', $s['host'], 'exam-groups', $s['admin'])->assertOk()->json('data');
        $this->assertSame(['main', 'continuous', 'continuous'], collect($list)->sortBy('id')->pluck('kind')->values()->all());
        $this->api('GET', $s['host'], "exam-groups/{$ca['id']}", $s['admin'])->assertOk()->assertJsonPath('data.kind', 'continuous');
    }
}
