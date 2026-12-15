<?php

namespace Tests\Feature\Academic;

use App\Models\{AcademicYear, AuditLog, Batch, FeeCategory, FeePayment, FeeRefund, Program, Student, YearStudent};
use App\Services\EnrollmentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

// D317 NYA.2: a paid place that was not promoted - (a) a special promotion with a reason confirms it and is marked and audited;
// (b) a cancel keeps the row as cancelled, names the receipts, and the refund is a new row while the payment stays as it was (D32).
class SpecialPromotionTest extends TestCase
{
    use RefreshDatabase;

    private function school(): array
    {
        Queue::fake();
        $this->travelTo('2026-11-10 10:00:00');
        $i = $this->makeInstitution('places', 'school');
        $admin = $this->makeUser($i, 'admin');
        $s = Tenancy::as($i, function () {
            $adm = FeeCategory::create(['name' => 'ভর্তি ফি', 'amount' => 1000, 'frequency' => 'once', 'completes_admission' => true]);
            $y26 = AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
            $y27 = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31']);
            [$six, $seven] = [Program::create(['name' => '৬ষ্ঠ']), Program::create(['name' => '৭ম'])];
            $old = Batch::create(['program_id' => $six->id, 'name' => 'ক', 'academic_year_id' => $y26->id]);
            $st = [];
            foreach ([1, 2, 3] as $n) {
                $st[$n] = Student::create(['student_id' => "S-$n", 'guardian_phone' => "0171111111$n"]);
                app(EnrollmentService::class)->enroll($st[$n], $old, ['enrolled_at' => '2026-01-05']);
            }
            return compact('adm', 'y27', 'six', 'seven', 'st');
        });
        return [$i, $admin, $this->hostOf($i), $s];
    }

    private function pay($host, $admin, Student $st, string $amount): void
    {
        $line = collect($this->api('GET', $host, "fees/dues?student_id={$st->id}", $admin)->json('data.lines'))->first(fn ($l) => $l['enrollment_id'] === null);
        $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $st->id, 'payment_method' => 'cash', 'lines' => [['key' => $line['key'], 'paid_amount' => $amount]]])->assertCreated();
    }

    public function test_special_promotion_confirms_a_paid_place(): void
    {
        [$i, $admin, $host, $s] = $this->school();
        $y = $s['y27']->id; $st = $s['st'][1];
        $this->api('POST', $host, "academic/years/{$y}/students", $admin, ['student_id' => $st->id, 'program_id' => $s['seven']->id])->assertCreated();
        $this->pay($host, $admin, $st, '500');
        $url = "academic/years/{$y}/students/{$st->id}/special-promote";
        $this->api('POST', $host, $url, $admin, ['reason' => ''])->assertStatus(422);
        $teacher = $this->makeUser($i, 'teacher');
        $this->api('POST', $host, $url, $teacher, ['reason' => 'সমন্বয়'])->assertForbidden();
        $this->api('POST', $host, $url, $admin, ['reason' => 'অসুস্থতার কারণে পরীক্ষা দিতে পারেনি'])->assertOk()
            ->assertJsonPath('data.status', 'confirmed')->assertJsonPath('data.promotion_kind', 'special')->assertJsonPath('data.special_reason', 'অসুস্থতার কারণে পরীক্ষা দিতে পারেনি');
        $this->api('POST', $host, $url, $admin, ['reason' => 'again'])->assertStatus(422)->assertJsonPath('error', 'already_promoted');
        Tenancy::as($i, function () use ($admin) {
            $log = AuditLog::where('action', 'year_student.special_promotion')->firstOrFail();
            $this->assertSame($admin->id, (int) $log->user_id);
            $this->assertStringNotContainsString('অসুস্থতা', json_encode($log->new_data, JSON_UNESCAPED_UNICODE), 'the reason is not in the log');
        });
        // another institution's year is a 404
        $other = $this->makeInstitution('places2', 'school');
        $foreign = Tenancy::as($other, fn () => AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31']));
        $this->api('POST', $host, "academic/years/{$foreign->id}/students/{$st->id}/special-promote", $admin, ['reason' => 'x x x'])->assertNotFound();
    }

    public function test_cancel_and_refund_keeps_the_payment(): void
    {
        [$i, $admin, $host, $s] = $this->school();
        $y = $s['y27']->id; $st = $s['st'][2];
        $this->api('POST', $host, "academic/years/{$y}/students", $admin, ['student_id' => $st->id, 'program_id' => $s['seven']->id])->assertCreated();
        $this->pay($host, $admin, $st, '600');
        $line = Tenancy::as($i, fn () => FeePayment::where('student_id', $st->id)->whereNull('enrollment_id')->where('fee_category_id', $s['adm']->id)->firstOrFail());

        $receipts = $this->api('DELETE', $host, "academic/years/{$y}/students/{$st->id}", $admin)->assertOk()->json('data.receipts');
        $this->assertSame([$line->receipt_no], $receipts);
        $this->assertSame('cancelled', Tenancy::as($i, fn () => YearStudent::where('student_id', $st->id)->value('status')), 'the row stays');

        $id = $this->api('POST', $host, 'fee-refunds', $admin, ['request_key' => (string) Str::uuid(), 'student_id' => $st->id, 'original_receipt_no' => $line->receipt_no,
            'refund_lines' => [['fee_payment_id' => $line->id, 'amount' => '600.00']], 'reason' => 'ভর্তি বাতিল', 'method' => 'cash'])->assertCreated()->json('data.id');
        $this->api('POST', $host, "fee-refunds/{$id}/approve", $admin)->assertOk();
        $this->api('POST', $host, "fee-refunds/{$id}/process", $admin)->assertOk();
        Tenancy::as($i, function () use ($line) {
            $this->assertSame(['600.00', $line->receipt_no], [(string) $line->fresh()->paid_amount, $line->fresh()->receipt_no], 'the payment row is untouched');
            $this->assertSame(1, FeePayment::where('reverses_id', $line->id)->count(), 'the refund is a new row');
            $this->assertGreaterThan(0, FeeRefund::count());
        });
    }

    // YE.2 (D337 (5), D317 (C)(a)): a teacher or staff member with the next-year page ticked "edit" may promote, give a special promotion
    // and cancel through the admin panel; "view" or no tick is refused
    public function test_an_edit_grant_on_the_next_year_page_allows_promotion_special_promotion_and_cancel(): void
    {
        [$i, $admin, $host, $s] = $this->school();
        $y = $s['y27']->id;
        foreach ([1, 2] as $n) $this->api('POST', $host, "academic/years/{$y}/students", $admin, ['student_id' => $s['st'][$n]->id, 'program_id' => $s['seven']->id])->assertCreated();
        $this->pay($host, $admin, $s['st'][1], '500');
        $panel = function ($user, string $method, string $path, array $data = []) use ($host) {
            $this->app['auth']->forgetGuards();
            return $this->json($method, "http://{$host}/api/v1/{$path}", $data, ['Authorization' => 'Bearer ' . $user->createToken('t')->plainTextToken, 'X-Admin-Panel' => '1']);
        };
        foreach (['teacher', 'institution_staff'] as $role) {
            $u = $this->makeUser($i, $role);
            $panel($u, 'POST', "academic/years/{$y}/students/{$s['st'][1]->id}/special-promote", ['reason' => 'সমন্বয়'])->assertForbidden();
            $this->api('PUT', $host, "admin/users/{$u->id}/page-grants", $admin, ['pages' => ['next-year'], 'access' => ['next-year' => 'view']])->assertOk();
            $panel($u, 'POST', "academic/years/{$y}/students/{$s['st'][1]->id}/special-promote", ['reason' => 'সমন্বয়'])->assertForbidden();
            $panel($u, 'DELETE', "academic/years/{$y}/students/{$s['st'][2]->id}")->assertForbidden();
            $this->api('PUT', $host, "admin/users/{$u->id}/page-grants", $admin, ['pages' => ['next-year'], 'access' => ['next-year' => 'edit']])->assertOk();
            $grantees[] = $u;
        }
        [$teacher, $staff] = $grantees;
        $panel($teacher, 'POST', "academic/years/{$y}/students/{$s['st'][1]->id}/special-promote", ['reason' => 'অসুস্থতার কারণে'])->assertOk()->assertJsonPath('data.promotion_kind', 'special');
        $panel($staff, 'DELETE', "academic/years/{$y}/students/{$s['st'][2]->id}")->assertOk();
        $panel($teacher, 'POST', "academic/years/{$y}/promote", ['student_ids' => [$s['st'][3]->id], 'program_id' => $s['seven']->id])->assertOk();
        Tenancy::as($i, function () use ($s, $teacher) {
            $this->assertSame('cancelled', YearStudent::where('student_id', $s['st'][2]->id)->value('status'));
            $this->assertSame($teacher->id, (int) AuditLog::where('action', 'year_student.special_promotion')->value('user_id'), 'the teacher is the actor');
        });
    }
}
