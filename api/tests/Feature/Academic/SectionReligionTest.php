<?php

namespace Tests\Feature\Academic;

use App\Models\{Batch, Program};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D316 REL.2: the section students list carries each member's religion; the section editor saves through PUT /students/{id}
class SectionReligionTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_section_list_shows_and_the_profile_saves_religion(): void
    {
        Queue::fake();
        $i = $this->makeInstitution('secrel', 'school');
        $admin = $this->makeUser($i, 'admin');
        $host = $this->hostOf($i);
        $batch = Tenancy::as($i, fn () => Batch::create(['program_id' => Program::create(['name' => '৮ম'])->id, 'name' => 'ক']));
        $sid = $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'Amin', 'batch_id' => $batch->id, 'roll_no' => 1])->assertCreated()->json('data.id');

        // D315 (2): religion is required at admission now, so the list shows the given one first
        $this->assertSame('islam', $this->api('GET', $host, "batches/{$batch->id}/students", $admin)->assertOk()->json('data.0.religion'));
        $this->api('PUT', $host, "students/{$sid}", $admin, ['religion' => 'hindu'])->assertOk();
        $this->assertSame('hindu', $this->api('GET', $host, "batches/{$batch->id}/students", $admin)->json('data.0.religion'));
        $this->api('PUT', $host, "students/{$sid}", $admin, ['religion' => 'Hindu'])->assertStatus(422);
    }
}
