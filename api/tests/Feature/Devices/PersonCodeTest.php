<?php

namespace Tests\Feature\Devices;

use App\Models\{AttendanceDevice, DevicePunch, PersonCredential, Student, Teacher};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D249 ADV.3: the pages name people by the IDs people know (student ID / employee ID) instead of row ids; the same limits apply
class PersonCodeTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_cards_and_unknown_punches_bound_by_code(): void
    {
        $s = $this->school('apc');
        $h = $s['host'];
        $admin = $s['admin'];
        [$mineCode, $sisterCode, $punch] = Tenancy::as($s['i'], function () use ($s) {
            $s['a']->forceFill(['teacher_id' => Teacher::where('user_id', $s['karimUser']->id)->value('id')])->save();
            $d = AttendanceDevice::create(['name' => 'Gate', 'key_id' => 'dev_apc', 'secret' => 'x']);
            $p = DevicePunch::create(['device_id' => $d->id, 'credential_value' => 'UNK', 'punched_at' => '2026-11-14 02:00:00', 'status' => 'unmatched']);
            return [Student::find($s['mine']->id)->student_id, Student::find($s['sister']->id)->student_id, $p->id];
        });

        $this->api('POST', $h, 'person-credentials', $admin, ['person_type' => 'student', 'person_code' => $mineCode, 'kind' => 'rfid', 'value' => 'C1'])->assertCreated()->assertJsonPath('data.person_id', $s['mine']->id);
        $this->api('POST', $h, 'person-credentials', $admin, ['person_type' => 'teacher', 'person_code' => 'T-K', 'kind' => 'device_user', 'value' => '5'])->assertCreated()->assertJsonPath('data.person_code', 'T-K');
        $this->api('POST', $h, 'person-credentials', $admin, ['person_type' => 'student', 'person_code' => 'NOPE', 'kind' => 'rfid', 'value' => 'C2'])->assertStatus(422);
        $this->api('POST', $h, 'person-credentials', $admin, ['person_type' => 'student', 'kind' => 'rfid', 'value' => 'C3'])->assertStatus(422)->assertJsonValidationErrors(['person_id', 'person_code']);
        $this->api('POST', $h, 'person-credentials', $s['karimUser'], ['person_type' => 'student', 'person_code' => $sisterCode, 'kind' => 'rfid', 'value' => 'C4'])->assertStatus(422);   // not the teacher's batch

        $this->api('POST', $h, "device-punches/{$punch}/assign", $admin, ['person_type' => 'student', 'person_code' => 'NOPE'])->assertStatus(422);
        $this->api('POST', $h, "device-punches/{$punch}/assign", $admin, ['person_type' => 'student', 'person_code' => $sisterCode])->assertOk();
        $this->assertSame($s['sister']->id, Tenancy::as($s['i'], fn () => PersonCredential::where('value', 'UNK')->value('person_id')));
    }
}
