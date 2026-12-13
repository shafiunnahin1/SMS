<?php

namespace Tests\Feature\Fees;

use App\Models\{AuditLog, Batch, Enrollment, FeeCategory, FeePayment, FeeWaiver, Institution, Program, Student, User};
use App\Services\DepartmentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Queue, Storage};
use Tests\TestCase;

// D275 ADF.3: discounts by amount or percent up to 100% - on the admission fee, the monthly fee (with a validity) and at the counter.
// The principal (admin) gives them; anyone else only requests one, which changes nothing until approved (at most the requested value).
// A discount never makes a due negative; nothing is deleted.
class FeeWaiverTest extends TestCase
{
    use RefreshDatabase;

    private function school(): array
    {
        Queue::fake();
        Storage::fake('private');
        $this->travelTo('2026-12-10 10:00:00');
        $i = $this->makeInstitution('adfwaive', 'school');
        $i->forceFill(['staff_department_mode' => 'department', 'enabled_modules' => ['fees' => true, 'students' => true, 'enrollments' => true]])->save();   // on for good: the test runs past the 30-day trial
        [$batch, $admission, $monthly] = Tenancy::as($i, function () {
            $monthly = FeeCategory::create(['name' => 'Monthly fee', 'amount' => '1000.00', 'frequency' => 'monthly']);
            $admission = FeeCategory::create(['name' => 'Admission fee', 'amount' => '3000.00', 'frequency' => 'once', 'completes_admission' => true]);
            return [Batch::create(['program_id' => Program::create(['name' => 'Class 6'])->id, 'name' => 'A']), $admission, $monthly];
        });
        return [$i, $this->makeUser($i, 'admin'), $this->hostOf($i), $batch, $admission, $monthly];
    }

    private function dues(string $host, User $admin, int $id): array
    {
        return collect($this->api('GET', $host, "fees/dues?student_id={$id}", $admin)->assertOk()->json('data.lines'))->keyBy('period')->all();
    }

    private function asStaff(Institution $i, User $staff, int $department, string $method, string $path, array $body = [])
    {
        $this->app['auth']->forgetGuards();
        return $this->json($method, 'http://' . $this->hostOf($i) . '/api/v1/' . $path, $body,
            ['Authorization' => 'Bearer ' . $staff->createToken('adf3')->plainTextToken, 'X-Department-Id' => (string) $department]);
    }

    public function test_a_full_discount_at_admission_completes_it_at_once(): void
    {
        [$i, $admin, $host, $batch, $admission, $monthly] = $this->school();
        // free admission: 100% on the admission fee and on the monthly fee, always
        $id = $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'Free Fixture', 'batch_id' => $batch->id, 'waivers' => [
            ['fee_category_id' => $admission->id, 'basis' => 'percent', 'value' => '100'],
            ['fee_category_id' => $monthly->id, 'basis' => 'percent', 'value' => '100', 'validity' => 'always'],
        ]])->assertCreated()->assertJsonPath('data.admission_complete', true)->json('data.id');
        Tenancy::as($i, function () use ($id) {
            $this->assertSame('active', Enrollment::where('student_id', $id)->value('status'));
            $this->assertSame(['full', 'full'], FeeWaiver::where('student_id', $id)->orderBy('id')->pluck('waiver_type')->all());
            $this->assertSame(['once', null], FeeWaiver::where('student_id', $id)->orderBy('id')->pluck('period')->all());
            $this->assertSame(2, AuditLog::where('action', 'fee_waiver.created')->count());
            $this->assertSame(1, AuditLog::where('action', 'admission.completed')->count());
        });
        $this->assertSame([], $this->dues($host, $admin, $id), 'nothing to pay');

        // half the admission fee: still incomplete, 1500 to pay
        $half = $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'Half Fixture', 'batch_id' => $batch->id, 'waivers' => [
            ['fee_category_id' => $admission->id, 'basis' => 'percent', 'value' => '50']]])->assertCreated()->assertJsonPath('data.admission_complete', false)->json('data.id');
        $line = $this->dues($host, $admin, $half)['once'];
        $this->assertSame(['3000.00', '1500.00', '1500.00'], [$line['gross'], $line['discount'], $line['amount']]);

        // D317 (H): the accountant collects fees, so gives the discount directly; the giver is recorded
        $accountant = $this->makeUser($i, 'accountant');
        $this->api('POST', $host, 'fees/waivers', $accountant, ['student_id' => $half, 'fee_category_id' => $admission->id, 'basis' => 'amount', 'value' => '1500', 'period' => 'once', 'reason' => 'Head teacher said yes'])
            ->assertCreated()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.given_by.id', $accountant->id);
        $this->assertArrayNotHasKey('once', $this->dues($host, $admin, $half), 'a direct discount applies at once');
    }

    public function test_a_request_changes_nothing_until_the_principal_decides(): void
    {
        [$i, $admin, $host, $batch, $admission, $monthly] = $this->school();
        Tenancy::as($i, fn () => FeeCategory::whereKey($admission->id)->update(['completes_admission' => false]));
        $id = $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'Request Fixture', 'batch_id' => $batch->id])->assertCreated()->json('data.id');
        // D317 (H): a fee collector now gives directly, so the requester here is staff with only the index/request keys (no fee collection)
        $asker = $this->makeUser($i, 'institution_staff');
        $asker->forceFill(['must_change_password' => false])->save();
        $desk = Tenancy::as($i, function () use ($admin, $asker) {
            $s = app(DepartmentService::class);
            $office = $s->create($admin, ['name' => 'Front desk']);
            $m = $s->addMember($admin, $office->id, ['user_id' => $asker->id]);
            $duty = $s->createDuty($admin, $office->id, ['code' => 'ASK', 'name' => 'Discount requests', 'permission_keys' => ['staff.fee_waiver.index', 'staff.fee_waiver.request']]);
            $s->assignDuties($admin, $m->id, ['duty_ids' => [$duty->id]]);
            return $office->id;
        });
        $ask = fn (string $method, string $path, array $body = []) => $this->asStaff($i, $asker, $desk, $method, $path, $body);

        $ask('POST', 'fees/waivers', ['student_id' => $id, 'fee_category_id' => $admission->id, 'basis' => 'amount', 'value' => '1000'])
            ->assertStatus(422)->assertJsonPath('error', 'waiver_period_required');
        $req = $ask('POST', 'fees/waivers', ['student_id' => $id, 'fee_category_id' => $admission->id, 'basis' => 'amount', 'value' => '1000', 'period' => 'once', 'reason' => 'Sibling'])
            ->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
        $this->assertSame('3000.00', $this->dues($host, $admin, $id)['once']['amount']);
        // a non-collector cannot decide its own request
        $this->asStaff($i, $asker, $desk, 'PATCH', "fees/waivers/{$req}/approve")->assertStatus(403);
        $this->assertSame([$req], array_column($ask('GET', 'fees/waivers?status=pending')->assertOk()->json('data'), 'id'));

        // the principal may lower it, never raise it
        $this->api('PATCH', $host, "fees/waivers/{$req}/approve", $admin, ['value' => '1200'])->assertStatus(422)->assertJsonPath('error', 'waiver_exceeds_request');
        $this->api('PATCH', $host, "fees/waivers/{$req}/approve", $admin, ['value' => '800'])->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.value', '800.00');
        $this->assertSame('2200.00', $this->dues($host, $admin, $id)['once']['amount']);
        $this->api('PATCH', $host, "fees/waivers/{$req}/reject", $admin, ['rejection_reason' => 'Late'])->assertStatus(422)->assertJsonPath('error', 'waiver_not_pending');

        // a rejected request changes nothing either
        $no = $ask('POST', 'fees/waivers', ['student_id' => $id, 'fee_category_id' => $monthly->id, 'basis' => 'percent', 'value' => '50', 'validity' => 'always'])->json('data.id');
        $this->api('PATCH', $host, "fees/waivers/{$no}/reject", $admin, ['rejection_reason' => 'No reason given'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->assertSame('1000.00', $this->dues($host, $admin, $id)['2026-12']['amount']);
        Tenancy::as($i, fn () => $this->assertSame(['fee_waiver.created', 'fee_waiver.approved', 'fee_waiver.created', 'fee_waiver.rejected'],
            AuditLog::where('action', 'like', 'fee_waiver.%')->orderBy('id')->pluck('action')->all()));
    }

    public function test_a_monthly_discount_ends_on_its_date_or_when_ended(): void
    {
        [$i, $admin, $host, $batch, $admission, $monthly] = $this->school();
        Tenancy::as($i, fn () => FeeCategory::whereKey($admission->id)->update(['completes_admission' => false]));
        $id = $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'Month Fixture', 'batch_id' => $batch->id])->assertCreated()->json('data.id');
        $this->api('POST', $host, 'fees/waivers', $admin, ['student_id' => $id, 'fee_category_id' => $monthly->id, 'basis' => 'percent', 'value' => '33.33',
            'validity' => 'until', 'valid_until' => '2027-01-31'])->assertCreated()->assertJsonPath('data.status', 'approved');
        $this->assertSame(['333.30', '666.70'], [$this->dues($host, $admin, $id)['2026-12']['discount'], $this->dues($host, $admin, $id)['2026-12']['amount']], 'percent of the gross, half up');

        $this->travelTo('2027-02-05 10:00:00');
        $d = $this->dues($host, $admin, $id);
        $this->assertSame('666.70', $d['2027-01']['amount'], 'January is inside the validity');
        $this->assertSame('1000.00', $d['2027-02']['amount'], 'February is after it');

        // "always" until the principal ends it: the current month keeps it, later months do not
        $always = $this->api('POST', $host, 'fees/waivers', $admin, ['student_id' => $id, 'fee_category_id' => $monthly->id, 'basis' => 'amount', 'value' => '100', 'validity' => 'always'])->assertCreated()->json('data.id');
        $this->assertSame('900.00', $this->dues($host, $admin, $id)['2027-02']['amount']);
        $this->api('PATCH', $host, "fees/waivers/{$always}/end", $admin)->assertOk()->assertJsonPath('data.running', false)->assertJsonPath('data.valid_until', '2027-02-05');
        $this->api('PATCH', $host, "fees/waivers/{$always}/end", $admin)->assertStatus(422)->assertJsonPath('error', 'waiver_not_active');
        $this->travelTo('2027-03-02 10:00:00');
        $d = $this->dues($host, $admin, $id);
        $this->assertSame(['900.00', '1000.00'], [$d['2027-02']['amount'], $d['2027-03']['amount']]);
        $this->assertSame(2, Tenancy::as($i, fn () => FeeWaiver::where('student_id', $id)->count()), 'ended, never deleted');
    }

    public function test_a_discount_never_makes_a_due_negative_and_the_counter_discount_is_the_principals(): void
    {
        [$i, $admin, $host, $batch, $admission, $monthly] = $this->school();
        Tenancy::as($i, fn () => FeeCategory::whereKey($admission->id)->update(['completes_admission' => false]));
        $id = $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'Cap Fixture', 'batch_id' => $batch->id])->assertCreated()->json('data.id');
        foreach ([['amount', '700'], ['percent', '60']] as [$basis, $value]) {
            $this->api('POST', $host, 'fees/waivers', $admin, ['student_id' => $id, 'fee_category_id' => $monthly->id, 'basis' => $basis, 'value' => $value, 'period' => '2026-12'])->assertCreated();
        }
        $this->assertArrayNotHasKey('2026-12', $this->dues($host, $admin, $id), '700 + 600 on a 1000 due: capped at 1000, nothing left, never negative');

        // the principal discounts at the counter: one receipt line with gross, discount and paid, and a discount row for that due
        $key = $this->dues($host, $admin, $id)['once']['key'];
        $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $id, 'payment_method' => 'cash', 'lines' => [['key' => $key, 'discount' => '3000']]])
            ->assertStatus(422);   // a counter discount must leave something to collect
        $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $id, 'payment_method' => 'cash', 'lines' => [['key' => $key, 'discount' => '500']]])->assertCreated();
        Tenancy::as($i, function () use ($id) {
            $p = FeePayment::where('student_id', $id)->where('month', 'once')->sole();
            $this->assertSame(['3000.00', '500.00', '2500.00', 'paid'], [(string) $p->amount, (string) $p->discount, (string) $p->paid_amount, $p->status]);
            $this->assertSame(1, FeeWaiver::where('student_id', $id)->where('period', 'once')->where('status', 'approved')->count());
        });
        $this->assertArrayNotHasKey('once', $this->dues($host, $admin, $id));
    }

    public function test_staff_with_the_request_key_only_ask(): void
    {
        [$i, $admin, $host, $batch, $admission, $monthly] = $this->school();
        $id = $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'Staff Fixture', 'batch_id' => $batch->id])->assertCreated()->json('data.id');
        $staff = $this->makeUser($i, 'institution_staff');
        $staff->forceFill(['must_change_password' => false])->save();
        [$withKey, $withoutKey] = Tenancy::as($i, function () use ($admin, $staff) {
            $s = app(DepartmentService::class);
            $office = $s->create($admin, ['name' => 'Office']);
            $m = $s->addMember($admin, $office->id, ['user_id' => $staff->id]);
            $duty = $s->createDuty($admin, $office->id, ['code' => 'WAIVE', 'name' => 'Discounts', 'permission_keys' => ['staff.fee_waiver.index', 'staff.fee_waiver.request']]);
            $s->assignDuties($admin, $m->id, ['duty_ids' => [$duty->id]]);
            $other = $s->create($admin, ['name' => 'Library']);
            $s->addMember($admin, $other->id, ['user_id' => $staff->id]);
            return [$office->id, $other->id];
        });
        $body = ['student_id' => $id, 'fee_category_id' => $admission->id, 'basis' => 'percent', 'value' => '100', 'period' => 'once'];
        $this->asStaff($i, $staff, $withoutKey, 'POST', 'fees/waivers', $body)->assertStatus(403);
        $this->asStaff($i, $staff, $withKey, 'POST', 'fees/waivers', $body)->assertCreated()->assertJsonPath('data.status', 'pending');
        $this->asStaff($i, $staff, $withKey, 'GET', 'fees/waivers')->assertOk();
        $this->assertSame('pending', Tenancy::as($i, fn () => Enrollment::where('student_id', $id)->value('status')), 'a 100% request does not complete the admission');

        // approved: the 100% discount completes the admission
        $w = Tenancy::as($i, fn () => FeeWaiver::where('student_id', $id)->value('id'));
        $this->api('PATCH', $host, "fees/waivers/{$w}/approve", $admin)->assertOk();
        $this->assertSame('active', Tenancy::as($i, fn () => Enrollment::where('student_id', $id)->value('status')));
        $this->asStaff($i, $staff, $withKey, 'PATCH', "fees/waivers/{$w}/end")->assertStatus(403);
    }

    public function test_a_teacher_in_department_mode_never_asks_for_their_own_child(): void
    {
        [$i, $admin, $host, $batch, $admission] = $this->school();
        $teacher = $this->makeUser($i, 'teacher');
        $teacher->forceFill(['must_change_password' => false, 'phone' => '01711440001'])->save();
        // the teacher admits their own child with their own number (no parent account is made for a staff number)
        $own = $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'Own Child Fixture', 'guardian_phone' => '01711440001', 'batch_id' => $batch->id])->assertCreated()->json('data.id');
        $other = $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'Other Child Fixture', 'batch_id' => $batch->id])->assertCreated()->json('data.id');
        $office = Tenancy::as($i, function () use ($admin, $teacher) {
            \App\Models\Teacher::create(['user_id' => $teacher->id, 'employee_id' => 'ADF3-T1']);
            $s = app(DepartmentService::class);
            $office = $s->create($admin, ['name' => 'Office']);
            $m = $s->addMember($admin, $office->id, ['user_id' => $teacher->id]);
            $duty = $s->createDuty($admin, $office->id, ['code' => 'WAIVE', 'name' => 'Discounts', 'permission_keys' => ['staff.fee_waiver.request']]);
            $s->assignDuties($admin, $m->id, ['duty_ids' => [$duty->id]]);
            return $office->id;
        });
        $body = fn ($sid) => ['student_id' => $sid, 'fee_category_id' => $admission->id, 'basis' => 'amount', 'value' => '500', 'period' => 'once'];
        $this->asStaff($i, $teacher, $office, 'POST', 'fees/waivers', $body($own))->assertStatus(403)->assertJsonPath('error', 'own_matter');
        $this->asStaff($i, $teacher, $office, 'POST', 'fees/waivers', $body($other))->assertCreated()->assertJsonPath('data.status', 'pending');
    }

    // D317 (H) WVR.1: whoever may collect fees gives a discount directly (discounts page, counter); the giver is recorded and filterable
    public function test_a_fee_collector_gives_a_discount_directly_and_the_list_filters_by_giver(): void
    {
        [$i, $admin, $host, $batch, $admission, $monthly] = $this->school();
        Tenancy::as($i, fn () => FeeCategory::whereKey($admission->id)->update(['completes_admission' => false]));
        $accountant = $this->makeUser($i, 'accountant');
        $a = $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'Counter Fixture', 'batch_id' => $batch->id])->assertCreated()->json('data.id');
        $this->api('POST', $host, 'fees/waivers', $accountant, ['student_id' => $a, 'fee_category_id' => $monthly->id, 'basis' => 'amount', 'value' => '100', 'period' => '2026-12'])
            ->assertCreated()->assertJsonPath('data.status', 'approved');
        $this->assertSame('900.00', $this->dues($host, $admin, $a)['2026-12']['amount'], 'the accountant discounts directly');
        $key = $this->dues($host, $admin, $a)['once']['key'];
        $this->api('POST', $host, 'fees/collect', $accountant, ['student_id' => $a, 'payment_method' => 'cash', 'lines' => [['key' => $key, 'discount' => '500']]])->assertCreated();
        Tenancy::as($i, function () use ($a, $accountant) {
            $p = FeePayment::where('student_id', $a)->where('month', 'once')->sole();
            $this->assertSame(['3000.00', '500.00', '2500.00', 'paid'], [(string) $p->amount, (string) $p->discount, (string) $p->paid_amount, $p->status]);
            $this->assertSame([$accountant->id], FeeWaiver::where('student_id', $a)->where('status', 'approved')->distinct()->pluck('requested_by')->all());
            $this->assertSame(0, FeeWaiver::where('student_id', $a)->whereColumn('requested_by', '!=', 'approved_by')->count(), 'giver = approver');
        });

        // staff: with fee collection in the department, direct; with only the request key, a request
        $b = $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'Staff Fixture', 'batch_id' => $batch->id])->assertCreated()->json('data.id');
        $staff = $this->makeUser($i, 'institution_staff');
        $staff->forceFill(['must_change_password' => false])->save();
        [$cash, $ask] = Tenancy::as($i, function () use ($admin, $staff) {
            $s = app(DepartmentService::class);
            $out = [];
            foreach ([['Cash', ['staff.fee_waiver.index', 'staff.fee_waiver.request', 'staff.fee.collect']], ['Desk', ['staff.fee_waiver.request']]] as [$name, $keys]) {
                $d = $s->create($admin, ['name' => $name]);
                $m = $s->addMember($admin, $d->id, ['user_id' => $staff->id]);
                $s->assignDuties($admin, $m->id, ['duty_ids' => [$s->createDuty($admin, $d->id, ['code' => strtoupper($name), 'name' => $name, 'permission_keys' => $keys])->id]]);
                $out[] = $d->id;
            }
            return $out;
        });
        $body = ['student_id' => $b, 'fee_category_id' => $admission->id, 'basis' => 'amount', 'value' => '300', 'period' => 'once', 'reason' => 'Verbal yes from the head teacher'];
        $this->asStaff($i, $staff, $ask, 'POST', 'fees/waivers', $body)->assertCreated()->assertJsonPath('data.status', 'pending');
        $this->asStaff($i, $staff, $cash, 'POST', 'fees/waivers', $body)->assertCreated()->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.reason', 'Verbal yes from the head teacher');
        $this->assertSame('2700.00', $this->dues($host, $admin, $b)['once']['amount']);

        // the head teacher reviews by giver
        $byStaff = $this->api('GET', $host, "fees/waivers?given_by={$staff->id}", $admin)->assertOk()->json('data');
        $this->assertCount(2, $byStaff);
        $this->assertSame([$staff->id], array_values(array_unique(array_column(array_column($byStaff, 'given_by'), 'id'))));
        $this->assertCount(2, $this->api('GET', $host, "fees/waivers?given_by={$accountant->id}", $admin)->assertOk()->json('data'));
        $this->assertCount(1, $this->api('GET', $host, "fees/waivers?given_by={$staff->id}&status=approved", $admin)->assertOk()->json('data'));
    }
}
