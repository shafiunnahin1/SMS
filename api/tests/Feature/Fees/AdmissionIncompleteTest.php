<?php

namespace Tests\Feature\Fees;

use App\Models\{AdmissionCycle, AuditLog, Batch, Enrollment, FeeCategory, ParentStudent, Program, Student, User};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Queue, Storage};
use Tests\TestCase;

// D275 ADF.2: a fee marked "completes admission" keeps a new student out of class lists and sign-in until it is paid;
// the admission then completes by itself (audit-logged). Without a marked fee for the class, admission completes at once.
// No application fee is charged any more (D209 amended).
class AdmissionIncompleteTest extends TestCase
{
    use RefreshDatabase;

    private function school(): array
    {
        Queue::fake();
        Storage::fake('private');
        $this->travelTo('2026-12-10 10:00:00');
        $i = $this->makeInstitution('adfschool', 'school');
        [$batch, $other] = Tenancy::as($i, function () {
            FeeCategory::create(['name' => 'Monthly fee', 'amount' => '800.00', 'frequency' => 'monthly']);
            $six = Program::create(['name' => 'Class 6']);
            $seven = Program::create(['name' => 'Class 7']);
            return [Batch::create(['program_id' => $six->id, 'name' => 'A']), Batch::create(['program_id' => $seven->id, 'name' => 'A'])];
        });
        return [$i, $this->makeUser($i, 'admin'), $this->hostOf($i), $batch, $other];
    }

    public function test_a_required_admission_fee_keeps_the_student_out_until_it_is_paid(): void
    {
        [$i, $admin, $host, $batch] = $this->school();
        // the admin marks the admission fee (once) as required; a monthly fee cannot be marked
        $this->api('POST', $host, 'fees/categories', $admin, ['name' => 'Admission fee', 'amount' => '2000', 'frequency' => 'once', 'completes_admission' => true])
            ->assertCreated()->assertJsonPath('data.completes_admission', true);
        $this->api('POST', $host, 'fees/categories', $admin, ['name' => 'Bad', 'amount' => '10', 'frequency' => 'monthly', 'completes_admission' => true])
            ->assertStatus(422)->assertJsonPath('error', 'completes_admission_frequency');

        $id = $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'Pending Fixture', 'guardian_phone' => '01711330001', 'batch_id' => $batch->id])
            ->assertCreated()->assertJsonPath('data.admission_complete', false)->json('data.id');
        $student = Tenancy::as($i, fn () => Student::with('user')->findOrFail($id));
        $this->assertSame('pending', Tenancy::as($i, fn () => Enrollment::where('student_id', $id)->value('status')));

        // not in the class list, but in the admin's incomplete-admission list
        $this->assertSame([], array_column($this->api('GET', $host, "students?batch_id={$batch->id}", $admin)->assertOk()->json('data'), 'id'));
        $this->assertSame([$id], array_column($this->api('GET', $host, 'students?admission=incomplete', $admin)->assertOk()->json('data'), 'id'));

        // no sign-in for the student, no portal for the parent
        $this->api('POST', $host, 'auth/login', null, ['login' => $student->student_id, 'password' => $student->user->issued_password])
            ->assertStatus(403)->assertJsonPath('error', 'admission_incomplete');
        $parent = Tenancy::as($i, fn () => User::findOrFail(ParentStudent::where('student_id', $id)->value('parent_user_id')));
        $this->api('GET', $host, "parent/fees?student_id={$id}", $parent)->assertStatus(403)->assertJsonPath('error', 'admission_incomplete');

        // only the admission fee is due (no monthly fee yet)
        $dues = $this->api('GET', $host, "fees/dues?student_id={$id}", $admin)->assertOk()->json('data');
        $this->assertSame(['once'], array_column($dues['lines'], 'period'));
        $this->assertSame('2000.00', $dues['total']);

        // a part payment leaves it incomplete; the rest completes it
        $key = $dues['lines'][0]['key'];
        $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $id, 'payment_method' => 'cash', 'lines' => [['key' => $key, 'paid_amount' => '500']]])->assertCreated();
        $this->assertSame('pending', Tenancy::as($i, fn () => Enrollment::where('student_id', $id)->value('status')));
        $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $id, 'payment_method' => 'cash', 'lines' => [['key' => $key]]])->assertCreated();

        Tenancy::as($i, function () use ($id, $batch) {
            $e = Enrollment::where('student_id', $id)->sole();
            $this->assertSame('active', $e->status);
            $this->assertTrue((bool) $e->is_primary);
            $this->assertSame('2026-12-10', $e->enrolled_at->toDateString(), 'enrolled_at unchanged');
            $this->assertSame($batch->id, Student::findOrFail($id)->batch_id, 'the batch cache follows');
            $this->assertSame(1, AuditLog::where('action', 'admission.completed')->where('model', 'Enrollment')->where('model_id', $e->id)->count());
        });
        $this->assertSame([$id], array_column($this->api('GET', $host, "students?batch_id={$batch->id}", $admin)->json('data'), 'id'));
        $this->assertSame([], $this->api('GET', $host, 'students?admission=incomplete', $admin)->json('data'));
        $this->api('GET', $host, "students/{$id}", $admin)->assertOk()->assertJsonPath('data.admission_complete', true);
        Tenancy::as($i, fn () => $parent->forceFill(['must_change_password' => false])->save());   // the first-password rule is not what this test checks
        $this->api('GET', $host, "parent/fees?student_id={$id}", $parent)->assertOk();
        $this->assertSame(['2026-12'], array_column($this->api('GET', $host, "fees/dues?student_id={$id}", $admin)->json('data.lines'), 'period'), 'now the monthly fee runs');
    }

    public function test_no_amount_for_the_class_or_no_marked_fee_completes_at_once(): void
    {
        [$i, $admin, $host, $batch, $other] = $this->school();
        $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'Free Fixture', 'batch_id' => $batch->id])
            ->assertCreated()->assertJsonPath('data.admission_complete', true);

        // a session fee (yearly) only for Class 7: Class 6 is not held back, Class 7 is, and owes this year's session fee
        Tenancy::as($i, function () use ($other) {
            $c = FeeCategory::create(['name' => 'Session fee', 'amount' => '0', 'frequency' => 'yearly', 'applicable_to' => 'program_specific', 'completes_admission' => true]);
            \App\Models\FeeStructure::create(['program_id' => $other->program_id, 'batch_id' => 0, 'academic_year_id' => 0, 'fee_category_id' => $c->id, 'amount' => '1500.00']);
        });
        $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'Six Fixture', 'batch_id' => $batch->id])->assertCreated()->assertJsonPath('data.admission_complete', true);
        $seven = $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'Seven Fixture', 'batch_id' => $other->id])
            ->assertCreated()->assertJsonPath('data.admission_complete', false)->json('data.id');
        $this->assertSame(['2026'], array_column($this->api('GET', $host, "fees/dues?student_id={$seven}", $admin)->json('data.lines'), 'period'));

        // a waiting seat counts: the same student cannot be admitted to the class again
        $this->api('POST', $host, 'enrollments', $admin, ['student_id' => $seven, 'batch_id' => $other->id])->assertStatus(422);

        // the principal may cancel the waiting admission (dropped; the row stays), and it leaves the incomplete list
        $eid = Tenancy::as($i, fn () => Enrollment::where('student_id', $seven)->value('id'));
        $this->api('POST', $host, "enrollments/{$eid}/end", $admin, ['status' => 'completed'])->assertStatus(422)->assertJsonPath('error', 'enrollment_not_active');
        $this->api('POST', $host, "enrollments/{$eid}/end", $admin, ['status' => 'dropped'])->assertOk();
        $this->assertSame('dropped', Tenancy::as($i, fn () => Enrollment::findOrFail($eid)->status));
        $this->assertSame([], $this->api('GET', $host, 'students?admission=incomplete', $admin)->json('data'));
    }

    public function test_the_application_fee_is_never_charged(): void
    {
        [$i, $admin, $host, $batch] = $this->school();
        $id = $this->api('POST', $host, 'admission/cycles', $admin, ['name' => 'Admission 2027', 'program_id' => $batch->program_id, 'seats' => 40,
            'apply_from' => '2026-12-10', 'apply_until' => '2026-12-31', 'application_fee' => '300', 'rule' => ['mode' => 'merit', 'waiting' => 2]])
            ->assertCreated()->assertJsonPath('data.application_fee', '0.00')->json('data.id');

        // an older draft that still has a fee opens free
        Tenancy::as($i, fn () => AdmissionCycle::whereKey($id)->update(['application_fee' => '300.00']));
        $this->api('POST', $host, "admission/cycles/{$id}/open", $admin)->assertOk()->assertJsonPath('data.application_fee', '0.00');
    }

    public function test_deleting_a_student_ends_the_admission_that_waits_for_its_fee(): void
    {
        [$i, $admin, $host, $batch] = $this->school();
        Tenancy::as($i, fn () => FeeCategory::create(['name' => 'Admission fee', 'amount' => '2000.00', 'frequency' => 'once', 'completes_admission' => true]));
        $add = fn (string $phone) => $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'Pending Fixture', 'guardian_phone' => $phone, 'batch_id' => $batch->id])
            ->assertCreated()->assertJsonPath('data.admission_complete', false)->json('data.id');
        [$gone, $stays] = [$add('01711330001'), $add('01711330002')];
        $key = $this->api('GET', $host, "fees/dues?student_id={$gone}", $admin)->assertOk()->json('data.lines.0.key');
        $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $gone, 'payment_method' => 'cash', 'lines' => [['key' => $key, 'paid_amount' => '500']]])->assertCreated();

        $this->api('DELETE', $host, "students/{$gone}", $admin)->assertOk();
        Tenancy::as($i, function () use ($gone, $stays) {
            $e = Enrollment::where('student_id', $gone)->sole();
            $this->assertSame(['dropped', '2026-12-10'], [$e->status, $e->left_at->toDateString()], 'ended, the row stays');
            $this->assertSame('500.00', (string) \App\Models\FeePayment::where('student_id', $gone)->sole()->paid_amount, 'the money stays (D32)');
            $this->assertSame('pending', Enrollment::where('student_id', $stays)->value('status'), 'another admission is untouched');
        });
    }
}
