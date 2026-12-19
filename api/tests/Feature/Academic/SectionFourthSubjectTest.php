<?php

namespace Tests\Feature\Academic;

use App\Models\{Batch, Enrollment, Program, Subject};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D310: the section's student list carries the 4th subject; saving only the 4th subject keeps the roll; a wrong one is refused
class SectionFourthSubjectTest extends TestCase
{
    use RefreshDatabase;

    public function test_section_list_carries_the_4th_subject_and_a_save_keeps_the_roll(): void
    {
        Queue::fake();
        $i = $this->makeInstitution('fourth', 'school');
        [$batch, $opt, $plain] = Tenancy::as($i, function () {
            $p = Program::create(['name' => 'P']);
            return [Batch::create(['program_id' => $p->id, 'name' => 'A']),
                Subject::create(['program_id' => $p->id, 'name' => 'Agri', 'is_optional' => true]),
                Subject::create(['program_id' => $p->id, 'name' => 'Bangla'])];
        });
        $admin = $this->makeUser($i, 'admin');
        $host = $this->hostOf($i);
        $sid = $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'Amin', 'batch_id' => $batch->id, 'roll_no' => 4])->assertCreated()->json('data.id');
        $eid = $this->api('GET', $host, "students/{$sid}/enrollments", $admin)->json('data.0.id');

        $this->assertNull($this->api('GET', $host, "batches/{$batch->id}/students", $admin)->assertOk()->json('data.0.optional_subject_id'));
        $this->api('PUT', $host, "enrollments/{$eid}", $admin, ['optional_subject_id' => $opt->id])->assertOk();
        $row = $this->api('GET', $host, "batches/{$batch->id}/students", $admin)->json('data.0');
        $this->assertSame([$opt->id, 4], [$row['optional_subject_id'], $row['roll_no']]);

        $this->api('PUT', $host, "enrollments/{$eid}", $admin, ['optional_subject_id' => $plain->id])->assertStatus(422);
        $this->api('PUT', $host, "enrollments/{$eid}", $admin, ['optional_subject_id' => null])->assertOk();
        Tenancy::as($i, fn () => $this->assertSame([null, 4], [Enrollment::find($eid)->optional_subject_id, Enrollment::find($eid)->roll_no]));
    }
}
