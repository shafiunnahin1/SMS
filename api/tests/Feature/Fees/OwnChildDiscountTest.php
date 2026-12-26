<?php

namespace Tests\Feature\Fees;

use App\Models\{Batch, FeeCategory, FeePayment, FeeWaiver, Program, Student};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Queue, Storage};
use Tests\Feature\Access\PanelRequests;
use Tests\TestCase;

// D275 ADF.3 + D353 (3): a person with the discounts, fee counter or students page ticked gives discounts as the admin does, but never
// for their own child - on the discounts page, with an admission, at the counter, or as a decision (403 `own_matter`).
class OwnChildDiscountTest extends TestCase
{
    use RefreshDatabase, PanelRequests;

    public function test_a_ticked_person_gives_discounts_but_never_for_their_own_child(): void
    {
        Queue::fake();
        Storage::fake('private');
        $this->travelTo('2026-12-10 10:00:00');
        $i = $this->makeInstitution('ownchild', 'school');
        $i->forceFill(['enabled_modules' => ['fees' => true, 'students' => true, 'enrollments' => true]])->save();
        $h = $this->hostOf($i);
        $admin = $this->makeUser($i, 'admin');
        [$batch, $once] = Tenancy::as($i, fn () => [Batch::create(['program_id' => Program::create(['name' => 'Class 6'])->id, 'name' => 'A']),
            FeeCategory::create(['name' => 'Session fee', 'amount' => '3000.00', 'frequency' => 'once'])]);
        $child = fn (string $name, string $phone, array $more = []) => ['gender' => 'male', 'religion' => 'islam', 'name' => $name, 'guardian_phone' => $phone, 'batch_id' => $batch->id] + $more;
        $rows = fn (int $student, string $table) => Tenancy::as($i, fn () => $table::where('student_id', $student)->count());

        foreach (['teacher' => '01711440001', 'accountant' => '01711440002', 'institution_staff' => '01711440003'] as $role => $phone) {
            $u = $this->tick($this->makeUser($i, $role), ['waivers' => 'edit', 'collect' => 'edit', 'students' => 'edit']);
            $u->forceFill(['phone' => $phone])->save();
            $own = $this->api('POST', $h, 'students', $admin, $child("Own $role", '+88' . $phone))->assertCreated()->json('data.id');   // written with the country code
            $other = $this->api('POST', $h, 'students', $admin, $child("Other $role", '01811440009'))->assertCreated()->json('data.id');
            $as = fn (string $method, string $path, array $data = []) => $this->panel($method, $h, $path, $u, $data);
            $give = fn (int $s) => ['student_id' => $s, 'fee_category_id' => $once->id, 'basis' => 'amount', 'value' => '500', 'period' => 'once'];

            // the discounts page
            $as('POST', 'fees/waivers', $give($own))->assertForbidden()->assertJsonPath('error', 'own_matter');
            $as('POST', 'fees/waivers', $give($other))->assertCreated()->assertJsonPath('data.status', 'approved');
            foreach (['approve' => [], 'reject' => ['rejection_reason' => 'Late'], 'end' => []] as $step => $body) {
                [$mine, $theirs] = Tenancy::as($i, fn () => array_map(fn ($s) => FeeWaiver::create(['student_id' => $s, 'fee_category_id' => $once->id, 'waiver_type' => 'partial', 'waiver_amount' => '10.00',
                    'period' => 'once', 'status' => $step === 'end' ? 'approved' : 'pending', 'requested_by' => $admin->id])->id, [$own, $other]));
                $as('PATCH', "fees/waivers/{$mine}/{$step}", $body)->assertForbidden()->assertJsonPath('error', 'own_matter');
                $as('PATCH', "fees/waivers/{$theirs}/{$step}", $body)->assertOk();
                Tenancy::as($i, fn () => $this->assertSame([$step === 'end' ? 'approved' : 'pending', null], [FeeWaiver::find($mine)->status, FeeWaiver::find($mine)->closed_at]));
            }
            $as('GET', 'fees/waivers')->assertOk();   // the list stays whole

            // the counter: their own child's fee may be taken, without a discount
            $key = $this->api('GET', $h, "fees/dues?student_id={$own}", $admin)->assertOk()->json('data.lines.0.key');
            $theirKey = $this->api('GET', $h, "fees/dues?student_id={$other}", $admin)->assertOk()->json('data.lines.0.key');
            $before = $rows($own, FeeWaiver::class);
            $as('POST', 'fees/collect', ['student_id' => $own, 'payment_method' => 'cash', 'lines' => [['key' => $key, 'paid_amount' => '100', 'discount' => '50']]])->assertForbidden()->assertJsonPath('error', 'own_matter');
            $as('POST', 'fees/collect', ['student_id' => $own, 'payment_method' => 'cash', 'keys' => [$key], 'paid' => '100', 'discount' => '50.00'])->assertForbidden()->assertJsonPath('error', 'own_matter');
            $this->assertSame([0, $before], [$rows($own, FeePayment::class), $rows($own, FeeWaiver::class)]);
            $as('POST', 'fees/collect', ['student_id' => $own, 'payment_method' => 'cash', 'keys' => [$key], 'paid' => '100', 'discount' => '0'])->assertCreated();
            $as('POST', 'fees/collect', ['student_id' => $other, 'payment_method' => 'cash', 'lines' => [['key' => $theirKey, 'paid_amount' => '100', 'discount' => '50']]])->assertCreated();

            // the admission form: no discount with their own number, no admission saved by halves
            $free = ['waivers' => [['fee_category_id' => $once->id, 'basis' => 'percent', 'value' => '100']]];
            $students = Tenancy::as($i, fn () => Student::count());
            $as('POST', 'students', $child("Second own $role", $phone, $free))->assertForbidden()->assertJsonPath('error', 'own_matter');
            Tenancy::as($i, fn () => $this->assertSame($students, Student::count()));
            $as('POST', 'students', $child("Second own $role", $phone))->assertCreated();
            $as('POST', 'students', $child("Third other $role", '01811440008', $free))->assertCreated();
        }

        // the head keeps every right
        $admin->forceFill(['phone' => '01711440009'])->save();
        $kid = $this->api('POST', $h, 'students', $admin, $child('Head child', '01711440009', ['waivers' => [['fee_category_id' => $once->id, 'basis' => 'percent', 'value' => '50']]]))->assertCreated()->json('data.id');
        $this->assertSame(1, $rows($kid, FeeWaiver::class));
    }
}
