<?php

namespace Tests\Feature\Mobile;

use App\Models\{Batch, DepartmentDutyAssignment, DepartmentMembership, Expense, FeeCategory, Program};
use App\Services\{DepartmentService, StudentService};
use App\Support\Tenancy;
use Illuminate\Support\Facades\Queue;

// D273 RM.2 staff part (mobile-app.md section 4, D90 / D101 / D169 / D279): a staff member's phone gets each entity only with the
// exact key its web read needs, held in an active department; fee heads, structures and notices stay closed as on the web; no
// department mode, no key or an ended membership gives nothing. One student's dues need X-Department-Id and staff.fee.dues there.
class MobileSyncStaffTest extends MobileTestCase
{
    /** department mode; staff in "Cash counter" (students, enrollments, cash day, expenses, dues) and "Office" (no keys) */
    private function world(string $slug, array $keys = ['staff.student.index', 'staff.enrollment.for_student', 'staff.cash_book.show', 'staff.expense.index', 'staff.fee.dues']): array
    {
        Queue::fake();
        $i = $this->makeInstitution($slug);
        $i->forceFill(['staff_department_mode' => 'department'])->save();
        $w = ['i' => $i];
        $w['admin'] = $this->user($i, 'admin', ['must_change_password' => false, 'email' => "admin@{$slug}.test"]);
        $w['staff'] = $this->user($i, 'institution_staff', ['must_change_password' => false, 'email' => "staff@{$slug}.test"]);
        Tenancy::as($i, function () use (&$w, $keys) {
            $s = app(DepartmentService::class);
            $w['cash'] = $s->create($w['admin'], ['name' => 'Cash counter']);
            $w['member'] = $s->addMember($w['admin'], $w['cash']->id, ['user_id' => $w['staff']->id]);
            $duty = $s->createDuty($w['admin'], $w['cash']->id, ['code' => 'FEE', 'name' => 'Fees', 'permission_keys' => $keys]);
            $s->assignDuties($w['admin'], $w['member']->id, ['duty_ids' => [$duty->id]]);
            $w['office'] = $s->create($w['admin'], ['name' => 'Office']);
            $s->addMember($w['admin'], $w['office']->id, ['user_id' => $w['staff']->id]);
            $p = Program::create(['name' => 'Class 6']);
            $a = Batch::create(['program_id' => $p->id, 'name' => 'A']);
            $w['s1'] = app(StudentService::class)->create(['name' => 'One', 'guardian_phone' => '01711000001'], $a, ['roll_no' => 1]);
            FeeCategory::create(['name' => 'Tuition', 'amount' => '600.00', 'frequency' => 'monthly', 'applicable_to' => 'all']);
            Expense::create(['category' => 'Electricity', 'title' => 'Bill', 'amount' => '200.00', 'expense_date' => now()->toDateString(),
                'payment_method' => 'cash', 'source' => 'manual', 'added_by' => $w['admin']->id]);
        });
        return $w;
    }

    private function token(array $w, string $uuid = self::UUID_A): string
    {
        return $this->phoneToken($w['i'], "staff@{$w['i']->slug}.test", $uuid);
    }

    public function test_staff_get_only_what_their_keys_open(): void
    {
        $w = $this->world('dhanmondi');
        $other = $this->world('mirpur');
        [$rows] = $this->snapshot($w['i'], $this->token($w));
        $this->assertSame(['students', 'enrollments', 'cash_day', 'expense_heads'], array_keys($rows));
        $this->assertSame([$w['s1']->id], self::idsOf($rows, 'students'));
        $this->assertNotContains($other['s1']->id, self::idsOf($rows, 'students'));
        $this->assertArrayNotHasKey('guardian_phone', $rows['students'][0]);
        $this->assertSame('200.00', $rows['cash_day'][0]['cash_out']);
        foreach (['fee_categories', 'fee_structures', 'notices', 'dues', 'programs', 'batches', 'exams'] as $e) $this->assertArrayNotHasKey($e, $rows);
    }

    public function test_programs_batches_and_subjects_follow_their_own_keys(): void
    {
        $w = $this->world('dhanmondi', ['staff.program.index', 'staff.batch.index', 'staff.subject.index']);
        [$rows] = $this->snapshot($w['i'], $this->token($w));
        $this->assertSame(['programs', 'batches', 'subjects'], array_keys($rows));
    }

    public function test_no_department_mode_or_an_ended_membership_gives_nothing(): void
    {
        $w = $this->world('dhanmondi');
        $w['i']->forceFill(['staff_department_mode' => 'legacy'])->save();
        [$rows] = $this->snapshot($w['i'], $this->token($w));
        $this->assertSame([], $rows);

        $w['i']->forceFill(['staff_department_mode' => 'department'])->save();
        Tenancy::as($w['i'], fn () => DepartmentMembership::whereKey($w['member']->id)->update(['ends_at' => now()->subDay()->toDateString()]));
        [$rows] = $this->snapshot($w['i'], $this->token($w, self::UUID_B));
        $this->assertSame([], $rows);
    }

    public function test_a_revoked_duty_expires_the_cursor_and_the_next_load_is_empty(): void
    {
        $w = $this->world('dhanmondi');
        $token = $this->token($w);
        [, $cursor] = $this->snapshot($w['i'], $token);
        Tenancy::as($w['i'], fn () => DepartmentDutyAssignment::where('membership_id', $w['member']->id)->update(['status' => 'revoked']));
        // the entity set changed: the old cursor no longer fits, the phone loads again and gets nothing
        $this->mobile('GET', $this->hostOf($w['i']), 'sync/changes?cursor=' . urlencode($cursor), $token)
            ->assertStatus(410)->assertJsonPath('error', 'cursor_expired');
        [$rows] = $this->snapshot($w['i'], $token);
        $this->assertSame([], $rows);
    }

    public function test_staff_read_one_students_dues_only_in_the_department_holding_the_key(): void
    {
        $w = $this->world('dhanmondi');
        $token = $this->token($w);
        $host = $this->hostOf($w['i']);
        $path = "students/{$w['s1']->id}/dues";
        $web = $this->api('GET', $host, "fees/dues?student_id={$w['s1']->id}", $w['admin'])->assertOk()->json('data');

        $data = $this->mobile('GET', $host, $path, $token, [], ['X-Department-Id' => (string) $w['cash']->id])->assertOk()->json('data');
        $this->assertSame($web['lines'], $data['lines']);
        $this->assertSame($web['total'], $data['total']);

        $this->mobile('GET', $host, $path, $token, [], ['X-Department-Id' => (string) $w['office']->id])->assertForbidden();
        $this->mobile('GET', $host, $path, $token)->assertForbidden();
        $this->mobile('GET', $host, $path, $token, [], ['X-Department-Id' => 'abc'])->assertForbidden();
    }
}
