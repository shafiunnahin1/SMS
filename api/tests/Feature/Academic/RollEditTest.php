<?php

namespace Tests\Feature\Academic;

use App\Models\{AuditLog, Batch, Enrollment, Program, Student};
use App\Services\EnrollmentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D295: one roll per section, the next roll when empty, a whole-section roll save in one transaction, an audit row per change.
class RollEditTest extends TestCase
{
    use RefreshDatabase;

    private function setUpSchool(string $slug = 'roll'): array
    {
        Queue::fake();
        $i = $this->makeInstitution($slug, 'school');
        [$a, $b] = Tenancy::as($i, function () {
            $p = Program::create(['name' => 'P']);
            return [Batch::create(['program_id' => $p->id, 'name' => 'A']), Batch::create(['program_id' => $p->id, 'name' => 'B'])];
        });
        return [$i, $this->makeUser($i, 'admin'), $this->hostOf($i), $a, $b];
    }

    private function admit($host, $admin, string $name, int $batch, ?int $roll = null): array
    {
        $id = $this->api('POST', $host, 'students', $admin, array_filter(['gender' => 'male', 'religion' => 'islam', 'name' => $name, 'batch_id' => $batch, 'roll_no' => $roll]))->assertCreated()->json('data.id');
        return [$id, $this->api('GET', $host, "students/{$id}/enrollments", $admin)->json('data.0.id')];
    }

    public function test_name_only_admission_gets_the_largest_roll_plus_one(): void
    {
        [$i, $admin, $host, $a, $b] = $this->setUpSchool();
        [$s1] = $this->admit($host, $admin, 'Amin', $a->id);
        $this->admit($host, $admin, 'Bina', $a->id, 7);
        [$s3] = $this->admit($host, $admin, 'Chand', $a->id);
        [$s4] = $this->admit($host, $admin, 'Dipu', $b->id);
        Tenancy::as($i, function () use ($s1, $s3, $s4) {
            $this->assertSame([1, 8, 1], [Student::find($s1)->roll_no, Student::find($s3)->roll_no, Student::find($s4)->roll_no], 'empty section -> 1; else max + 1');
        });
    }

    public function test_two_admissions_one_after_another_through_the_service_never_share_a_roll(): void
    {
        [$i, , , $a] = $this->setUpSchool();
        Tenancy::as($i, function () use ($a) {
            $svc = app(EnrollmentService::class);
            $x = $svc->enroll(Student::create(['student_id' => 'X1']), $a);
            $y = $svc->enroll(Student::create(['student_id' => 'Y1']), $a);
            $this->assertNotSame($x->roll_no, $y->roll_no);
        });
    }

    public function test_editing_a_roll_updates_both_places_rejects_a_taken_roll_and_is_audited(): void
    {
        [$i, $admin, $host, $a, $b] = $this->setUpSchool();
        [$s1, $e1] = $this->admit($host, $admin, 'Ayesha Siddika', $a->id, 5);
        [$s2, $e2] = $this->admit($host, $admin, 'Rafi', $a->id, 6);

        $this->api('PUT', $host, "enrollments/{$e2}", $admin, ['roll_no' => 5])->assertStatus(422)->assertSee('Ayesha Siddika');
        $this->api('PUT', $host, "enrollments/{$e2}", $admin, ['roll_no' => 9, 'note' => 'moved'])->assertOk()->assertJsonPath('data.roll_no', 9)->assertJsonPath('data.note', 'moved');
        Tenancy::as($i, function () use ($s2, $e2) {
            $this->assertSame(9, Enrollment::find($e2)->roll_no);
            $this->assertSame(9, Student::find($s2)->roll_no, 'the students.roll_no cache follows');
            $log = AuditLog::where('action', 'enrollment.roll_changed')->where('model_id', $e2)->first();
            $this->assertEquals(['old_roll' => 6, 'new_roll' => 9], array_intersect_key($log->new_data, ['old_roll' => 0, 'new_roll' => 0]));
            $this->assertNotNull($log->user_id);
        });
    }

    public function test_the_same_roll_in_another_section_is_fine(): void
    {
        [$i, $admin, $host, $a, $b] = $this->setUpSchool();
        $this->admit($host, $admin, 'Science', $a->id, 1);
        [, $e] = $this->admit($host, $admin, 'Business', $b->id, 2);
        $this->api('PUT', $host, "enrollments/{$e}", $admin, ['roll_no' => 1])->assertOk()->assertJsonPath('data.roll_no', 1);
    }

    public function test_a_whole_section_save_swaps_rolls_and_one_bad_row_saves_nothing(): void
    {
        [$i, $admin, $host, $a, $b] = $this->setUpSchool();
        [$s1, $e1] = $this->admit($host, $admin, 'One', $a->id, 5);
        [$s2, $e2] = $this->admit($host, $admin, 'Two', $a->id, 7);
        [, $e3] = $this->admit($host, $admin, 'Three', $a->id, 8);
        [, $other] = $this->admit($host, $admin, 'Other', $b->id, 1);

        $this->api('PUT', $host, "batches/{$a->id}/rolls", $admin, ['rolls' => [['enrollment_id' => $e1, 'roll_no' => 7], ['enrollment_id' => $e2, 'roll_no' => 5]]])
            ->assertOk()->assertJsonPath('data.changed', 2);
        Tenancy::as($i, fn () => $this->assertSame([7, 5], [Student::find($s1)->roll_no, Student::find($s2)->roll_no]));

        // a duplicate in the final set -> nothing saved
        $this->api('PUT', $host, "batches/{$a->id}/rolls", $admin, ['rolls' => [['enrollment_id' => $e1, 'roll_no' => 1], ['enrollment_id' => $e2, 'roll_no' => 8]]])->assertStatus(422);
        // an enrollment of another section -> nothing saved
        $this->api('PUT', $host, "batches/{$a->id}/rolls", $admin, ['rolls' => [['enrollment_id' => $e1, 'roll_no' => 2], ['enrollment_id' => $other, 'roll_no' => 3]]])->assertStatus(422);
        Tenancy::as($i, fn () => $this->assertSame([7, 5, 8], [Enrollment::find($e1)->roll_no, Enrollment::find($e2)->roll_no, Enrollment::find($e3)->roll_no]));
    }

    public function test_another_institution_gets_404_and_teacher_or_parent_get_403(): void
    {
        [$i, $admin, $host, $a] = $this->setUpSchool('roll1');
        [, $e] = $this->admit($host, $admin, 'Mine', $a->id, 1);
        [$j, $admin2, $host2] = $this->setUpSchool('roll2');
        $this->api('PUT', $host2, "enrollments/{$e}", $admin2, ['roll_no' => 3])->assertNotFound();
        $this->api('PUT', $host2, "batches/{$a->id}/rolls", $admin2, ['rolls' => [['enrollment_id' => $e, 'roll_no' => 3]]])->assertNotFound();
        foreach (['teacher', 'parent'] as $role) {
            $u = $this->makeUser($i, $role);
            $this->api('PUT', $host, "enrollments/{$e}", $u, ['roll_no' => 3])->assertForbidden();
            $this->api('PUT', $host, "batches/{$a->id}/rolls", $u, ['rolls' => [['enrollment_id' => $e, 'roll_no' => 3]]])->assertForbidden();
        }
        Tenancy::as($i, fn () => $this->assertSame(1, Enrollment::find($e)->roll_no));
    }

    public function test_the_profile_saves_the_board_registration_and_roll(): void
    {
        [, $admin, $host, $a] = $this->setUpSchool();
        [$id] = $this->admit($host, $admin, 'Board', $a->id);
        $this->api('PUT', $host, "students/{$id}", $admin, ['board_reg_no' => '1234567890', 'board_roll_no' => '445566'])->assertOk()
            ->assertJsonPath('data.board_reg_no', '1234567890')->assertJsonPath('data.board_roll_no', '445566');
    }
}
