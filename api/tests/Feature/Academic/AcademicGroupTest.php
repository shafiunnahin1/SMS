<?php

namespace Tests\Feature\Academic;

use App\Models\{AcademicGroup, Batch, Enrollment, Program, Student};
use App\Services\Academic\AcademicGroupService;
use App\Services\EnrollmentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Artisan, Queue};
use Tests\TestCase;

// D296: class -> group -> section
class AcademicGroupTest extends TestCase
{
    use RefreshDatabase;

    private function school(string $slug = 'grp'): array
    {
        Queue::fake();
        $i = $this->makeInstitution($slug, 'school');
        return [$i, $this->makeUser($i, 'admin'), $this->hostOf($i)];
    }

    public function test_default_groups_and_the_institutions_own(): void
    {
        [, $admin, $host] = $this->school();
        $names = $this->api('GET', $host, 'academic-groups', $admin)->assertOk()->json('data.*.name');
        $this->assertSame(['বিজ্ঞান', 'ব্যবসায় শিক্ষা', 'মানবিক'], $names);
        $this->api('POST', $host, 'academic-groups', $admin, ['name' => 'সাধারণ'])->assertCreated();
        $this->api('POST', $host, 'academic-groups', $admin, ['name' => 'সাধারণ'])->assertStatus(422);
        $this->assertCount(4, $this->api('GET', $host, 'academic-groups', $admin)->json('data'));
        $this->api('GET', $host, 'academic-groups', $this->makeUser(\App\Models\Institution::first(), 'teacher'))->assertOk();
    }

    public function test_a_new_class_9_to_12_has_groups_and_the_section_rules(): void
    {
        [, $admin, $host] = $this->school();
        $ten = $this->api('POST', $host, 'programs', $admin, ['name' => '১০ম', 'numeric_name' => 10])->assertCreated()->json('data');
        $eight = $this->api('POST', $host, 'programs', $admin, ['name' => '৮ম', 'numeric_name' => 8])->assertCreated()->json('data');
        $this->assertTrue($ten['has_groups']);
        $this->assertFalse($eight['has_groups']);
        $sci = $this->api('GET', $host, 'academic-groups', $admin)->json('data.0.id');

        $this->api('POST', $host, 'batches', $admin, ['program_id' => $ten['id'], 'name' => 'A'])->assertStatus(422)->assertJsonValidationErrors('group_id');
        $this->api('POST', $host, 'batches', $admin, ['program_id' => $eight['id'], 'name' => 'ক', 'group_id' => $sci])->assertStatus(422)->assertJsonValidationErrors('group_id');
        $this->api('POST', $host, 'batches', $admin, ['program_id' => $eight['id'], 'name' => ''])->assertCreated();   // D401 (2): a school's section may have no name
        $a = $this->api('POST', $host, 'batches', $admin, ['program_id' => $ten['id'], 'name' => 'A', 'group_id' => $sci])->assertCreated();
        $this->assertSame('১০ম — বিজ্ঞান — A', $a->json('data.label'));
        $this->api('POST', $host, 'batches', $admin, ['program_id' => $ten['id'], 'name' => 'A', 'group_id' => $sci])->assertStatus(422)->assertJsonValidationErrors('name');
        $only = $this->api('POST', $host, 'batches', $admin, ['program_id' => $ten['id'], 'name' => '', 'group_id' => $sci + 2])->assertCreated();
        $this->assertSame('১০ম — মানবিক', $only->json('data.label'), 'one section of a group may have no name');
        $k = $this->api('POST', $host, 'batches', $admin, ['program_id' => $eight['id'], 'name' => 'ক'])->assertCreated();
        $this->assertSame('৮ম — ক', $k->json('data.label'));

        $list = collect($this->api('GET', $host, "batches?program_id={$ten['id']}&group_id={$sci}", $admin)->assertOk()->json('data'));
        $this->assertSame(['১০ম — বিজ্ঞান — A'], $list->pluck('label')->all(), 'filter: class -> group');
    }

    public function test_split_command_lists_first_then_moves_the_group_without_touching_enrollments(): void
    {
        [$i] = $this->school();
        [$sci, $biz, $plain, $e] = Tenancy::as($i, function () {
            $p = Program::create(['name' => 'Class 10', 'numeric_name' => 10]);
            $sci = Batch::create(['program_id' => $p->id, 'name' => 'বিজ্ঞান']);
            $biz = Batch::create(['program_id' => $p->id, 'name' => 'বাণিজ্য B']);
            $plain = Batch::create(['program_id' => $p->id, 'name' => 'Rose']);
            $e = app(EnrollmentService::class)->enroll(Student::create(['student_id' => 'G1']), $sci, ['roll_no' => 4]);
            return [$sci, $biz, $plain, $e];
        });

        Artisan::call('academic:split-groups');
        $this->assertStringContainsString('বিজ্ঞান', Artisan::output());
        Tenancy::as($i, fn () => $this->assertNull($sci->fresh()->group_id, 'dry-run changes nothing'));

        Artisan::call('academic:split-groups', ['--apply' => true]);
        Tenancy::as($i, function () use ($sci, $biz, $plain, $e) {
            $codes = AcademicGroup::pluck('code', 'id');
            $this->assertSame(['science', ''], [$codes[$sci->fresh()->group_id], $sci->fresh()->name]);
            $this->assertSame(['business', 'B'], [$codes[$biz->fresh()->group_id], $biz->fresh()->name], 'বাণিজ্য = ব্যবসায় শিক্ষা');
            $this->assertNull($plain->fresh()->group_id);
            $after = Enrollment::find($e->id);
            $this->assertSame([$sci->id, 4, 'active'], [$after->batch_id, $after->roll_no, $after->status], 'enrollment and roll unchanged');
            $this->assertSame('Class 10 — বিজ্ঞান', $sci->fresh()->load('program', 'group')->label());
        });
    }

    public function test_split_name_reads_bangla_and_english_group_words(): void
    {
        $this->assertSame(['science', ''], AcademicGroupService::splitName('Science'));
        $this->assertSame(['business', 'A'], AcademicGroupService::splitName('ব্যবসায় শিক্ষা - A'));
        $this->assertSame(['humanities', 'খ'], AcademicGroupService::splitName('মানবিক খ'));
        $this->assertNull(AcademicGroupService::splitName('গোলাপ'));
    }

    public function test_another_institutions_group_is_404_and_a_teacher_cannot_add_one(): void
    {
        [$i, $admin, $host] = $this->school('grpa');
        $id = $this->api('GET', $host, 'academic-groups', $admin)->json('data.0.id');
        [$j, $admin2, $host2] = $this->school('grpb');
        $this->api('PUT', $host2, "academic-groups/{$id}", $admin2, ['name' => 'X'])->assertNotFound();
        $this->api('POST', $host, 'academic-groups', $this->makeUser($i, 'teacher'), ['name' => 'X'])->assertForbidden();
    }
}
