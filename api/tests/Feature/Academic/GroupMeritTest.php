<?php

namespace Tests\Feature\Academic;

use App\Models\Result;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D296 GRP.4: the merit list of a whole class, of a class + group (every section of the group together), or of one section
class GroupMeritTest extends TestCase
{
    use RefreshDatabase, ExamFixture, GroupedFixture;

    public function test_merit_list_by_group_uses_that_groups_full_marks_and_the_levels_add_up(): void
    {
        $s = $this->grouped('gmer');
        $exam = $this->exam($s);
        Tenancy::as($s['i'], function () use ($s, $exam) {
            foreach ([['mine', 80, 70], ['other', 60, 50]] as [$k, $b, $p]) {
                Result::create(['exam_id' => $exam, 'student_id' => $s[$k]->id, 'subject_id' => $s['bangla']->id, 'marks_obtained' => $b]);
                Result::create(['exam_id' => $exam, 'student_id' => $s[$k]->id, 'subject_id' => $s['physics']->id, 'marks_obtained' => $p]);
            }
            Result::create(['exam_id' => $exam, 'student_id' => $s['sister']->id, 'subject_id' => $s['bangla']->id, 'marks_obtained' => 90]);
        });
        $get = fn (string $q) => $this->api('GET', $s['host'], "exams/{$exam}/merit-list{$q}", $s['admin'])->assertOk()->json('data');

        $sci = $get("?group_id={$s['sci']}");
        $this->assertEquals(200, $sci['full_marks']);
        $this->assertEqualsCanonicalizing([$s['mine']->id, $s['other']->id], array_column($sci['rows'], 'student_id'));
        $this->assertSame('বিজ্ঞান', $sci['rows'][0]['group']);

        $hum = $get("?group_id={$s['hum']}");
        $this->assertEquals(100, $hum['full_marks'], 'physics is a science subject');
        $this->assertEquals([90.0, 1], [(float) $hum['rows'][0]['percentage'], $hum['rows'][0]['rank']]);

        $all = $get('');
        $this->assertCount(count($sci['rows']) + count($hum['rows']), $all['rows'], 'class = sum of its groups');
        $this->assertEquals(90.0, (float) collect($all['rows'])->firstWhere('student_id', $s['sister']->id)['percentage'], 'each student over their own group\'s full marks');
        $this->assertCount(2, $get("?batch_id={$s['a']->id}")['rows'], 'one section');
    }
}
