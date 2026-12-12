<?php

namespace Tests\Feature\Academic;

use App\Models\{AuditLog, Batch, Student, Teacher};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D287 TSA.1: a teacher lists and views every student (`mine=1` = own classes/sections); edits only students of their own
// classes/sections and only name, photo, address, date of birth and guardian phone; never admits or deletes; each edit is audited
// with field names only (no values).
class TeacherStudentAccessTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    private function setUpSchool(): array
    {
        $s = $this->school('tsa');
        Tenancy::as($s['i'], fn () => Batch::whereKey($s['a']->id)->update(['teacher_id' => Teacher::where('user_id', $s['karimUser']->id)->value('id')]));
        return $s;
    }

    public function test_a_teacher_sees_every_student_and_mine_narrows_to_own_classes(): void
    {
        $s = $this->setUpSchool(); $h = $s['host']; $t = $s['karimUser'];
        $all = $this->api('GET', $h, 'students', $t)->assertOk();
        $this->assertCount(3, $all->json('data'));
        $this->assertSame(3, $all->json('meta.total'), 'the list reports the total so the screen can page through every student');
        $this->assertArrayHasKey('academic_year', $all->json('data.0.batch'), 'the class year travels with the list row');
        $mine = collect($this->api('GET', $h, 'students?mine=1', $t)->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
        $this->assertSame(collect([$s['mine']->id, $s['other']->id])->sort()->values()->all(), $mine);
        $this->api('GET', $h, "students/{$s['sister']->id}", $t)->assertOk();   // another section: view yes
        $this->assertCount(0, $this->api('GET', $h, 'students?mine=1', $s['otherUser'])->assertOk()->json('data'), 'a teacher with no class sees none under mine');
    }

    public function test_a_teacher_edits_only_own_students_and_only_the_five_fields(): void
    {
        $s = $this->setUpSchool(); $h = $s['host']; $t = $s['karimUser'];
        $this->api('PUT', $h, "students/{$s['mine']->id}", $t, ['address' => 'Road 1', 'date_of_birth' => '2012-01-05', 'name' => 'Mine Rahman'])
            ->assertOk()->assertJsonPath('data.address', 'Road 1');
        Tenancy::as($s['i'], function () use ($s) {
            $this->assertSame('Road 1', Student::find($s['mine']->id)->address);
            $log = AuditLog::where('action', 'student.updated_by_teacher')->sole();
            $this->assertEqualsCanonicalizing(['address', 'date_of_birth', 'name'], $log->new_data['fields']);
            $this->assertStringNotContainsString('Road 1', json_encode($log->new_data), 'field names only, no values');
        });
        // another section's student, a forbidden field, a teacher with no class: 403 and nothing changes
        $this->api('PUT', $h, "students/{$s['sister']->id}", $t, ['address' => 'X'])->assertForbidden();
        $this->api('PUT', $h, "students/{$s['mine']->id}", $t, ['address' => 'Y', 'status' => 'inactive'])->assertForbidden();
        $this->api('PUT', $h, "students/{$s['mine']->id}", $t, ['father_name' => 'Z'])->assertForbidden();
        $this->api('PUT', $h, "students/{$s['mine']->id}", $s['otherUser'], ['address' => 'W'])->assertForbidden();
        Tenancy::as($s['i'], function () use ($s) {
            $this->assertNull(Student::find($s['sister']->id)->address, "another section's student is untouched");
            $st = Student::find($s['mine']->id);
            $this->assertSame(['Road 1', 'active', null], [$st->address, $st->status, $st->father_name]);
            $this->assertSame(1, AuditLog::where('action', 'student.updated_by_teacher')->count());
        });
    }

    public function test_a_teacher_never_admits_or_deletes_and_the_admin_is_unchanged(): void
    {
        $s = $this->setUpSchool(); $h = $s['host']; $t = $s['karimUser'];
        $this->api('POST', $h, 'students', $t, ['name' => 'New', 'guardian_phone' => '01711000009'])->assertForbidden();
        $this->api('DELETE', $h, "students/{$s['mine']->id}", $t)->assertForbidden();
        $this->api('PUT', $h, "students/{$s['sister']->id}", $s['admin'], ['father_name' => 'F', 'status' => 'active'])->assertOk();
        Tenancy::as($s['i'], fn () => $this->assertSame(0, AuditLog::where('action', 'student.updated_by_teacher')->count()));
    }
}
