<?php

namespace Tests\Feature\Mobile;

use App\Models\{Batch, Expense, FeeCategory, FeeStructure, ParentStudent, Program, Student};
use App\Services\{FeeService, StudentService};
use App\Support\Tenancy;
use Illuminate\Support\Facades\Queue;

// D273 / D276 RM.2 part 3 (mobile-app.md section 4): admin and accountant get fee heads and structures, today's cash day and the
// expense heads (the accountant also the student list); a parent / student only the child's own open dues, exactly the portal's
// lines; computed entities (dues, cash day) come again whole when their content hash changes. Never money as floats (G9).
class MobileSyncMoneyTest extends MobileTestCase
{
    /** Class 6, batch A: s1 (the student) and s2 (the parent's child); Tuition 600 a month for all; one electricity bill today */
    private function world(string $slug): array
    {
        Queue::fake();
        $i = $this->makeInstitution($slug);
        $w = ['i' => $i];
        foreach (['admin', 'accountant', 'teacher', 'parent', 'student'] as $role) {
            $w[$role] = $this->user($i, $role, ['must_change_password' => false, 'email' => "{$role}@{$slug}.test"]);
        }
        Tenancy::as($i, function () use (&$w) {
            $p = Program::create(['name' => 'Class 6']);
            $a = Batch::create(['program_id' => $p->id, 'name' => 'A']);
            $svc = app(StudentService::class);
            $w['s1'] = $svc->create(['name' => 'One', 'guardian_phone' => '01711000001'], $a, ['roll_no' => 1]);
            $w['s2'] = $svc->create(['name' => 'Two', 'guardian_phone' => '01711000002'], $a, ['roll_no' => 2]);
            Student::whereKey($w['s1']->id)->update(['user_id' => $w['student']->id]);
            ParentStudent::create(['parent_user_id' => $w['parent']->id, 'student_id' => $w['s2']->id, 'relationship' => 'mother']);
            $w['tuition'] = FeeCategory::create(['name' => 'Tuition', 'amount' => '600.00', 'frequency' => 'monthly', 'applicable_to' => 'all']);
            $w['structure'] = FeeStructure::create(['program_id' => $p->id, 'batch_id' => 0, 'fee_category_id' => $w['tuition']->id, 'amount' => '650.00']);
            Expense::create(['category' => 'Electricity', 'title' => 'Bill', 'amount' => '200.00', 'expense_date' => now()->toDateString(),
                'payment_method' => 'cash', 'source' => 'manual', 'added_by' => $w['admin']->id]);
        });
        return $w;
    }

    private function token(array $w, string $role, string $uuid = self::UUID_A): string
    {
        return $this->phoneToken($w['i'], "{$role}@{$w['i']->slug}.test", $uuid);
    }

    public function test_the_accountant_gets_students_fee_heads_the_cash_day_and_expense_heads(): void
    {
        $w = $this->world('dhanmondi');
        $other = $this->world('mirpur');

        [$rows] = $this->snapshot($w['i'], $this->token($w, 'accountant'));
        $this->assertSame([$w['s1']->id, $w['s2']->id], self::idsOf($rows, 'students'));
        $this->assertArrayNotHasKey('guardian_phone', $rows['students'][0], 'the list carries no guardian number');
        $this->assertSame([$w['tuition']->id], self::idsOf($rows, 'fee_categories'));
        $this->assertSame('600.00', $rows['fee_categories'][0]['amount'], 'money as a string');
        $this->assertSame([$w['structure']->id], self::idsOf($rows, 'fee_structures'));
        $this->assertSame('650.00', $rows['fee_structures'][0]['amount']);
        $this->assertCount(1, $rows['cash_day']);
        $this->assertSame(now()->toDateString(), $rows['cash_day'][0]['date']);
        $this->assertSame('open', $rows['cash_day'][0]['status']);
        $this->assertSame('200.00', $rows['cash_day'][0]['cash_out']);
        $this->assertSame([['id' => 'Electricity', 'name' => 'Electricity']], $rows['expense_heads']);
        $this->assertArrayNotHasKey('dues', $rows, 'per-student dues are looked up when a student is opened');
        foreach ([$other['s1']->id, $other['s2']->id] as $id) $this->assertNotContains($id, self::idsOf($rows, 'students'));
        $this->assertNotContains($other['tuition']->id, self::idsOf($rows, 'fee_categories'));
    }

    public function test_parent_and_student_get_only_their_own_open_dues(): void
    {
        $w = $this->world('dhanmondi');
        $expected = fn (Student $s) => Tenancy::as($w['i'], fn () => app(FeeService::class)->dueLines($s)->pluck('key')->sort()->values()->all());

        [$rows] = $this->snapshot($w['i'], $this->token($w, 'parent'));
        $this->assertNotEmpty($rows['dues']);
        $this->assertSame([$w['s2']->id], array_values(array_unique(array_column($rows['dues'], 'student_id'))), 'only the own child');
        $ids = array_column($rows['dues'], 'id'); sort($ids);
        $this->assertSame($expected($w['s2']), $ids, 'exactly the portal\'s lines');
        $this->assertIsString($rows['dues'][0]['amount']);
        $this->assertArrayNotHasKey('fee_categories', $rows);
        $this->assertArrayNotHasKey('cash_day', $rows);

        [$rows] = $this->snapshot($w['i'], $this->token($w, 'student', self::UUID_B));
        $this->assertSame([$w['s1']->id], array_values(array_unique(array_column($rows['dues'], 'student_id'))));
    }

    public function test_a_payment_sends_the_dues_and_the_cash_day_again_and_nothing_else_changes(): void
    {
        $w = $this->world('dhanmondi');
        $parent = $this->token($w, 'parent');
        $accountant = $this->token($w, 'accountant', self::UUID_B);
        [$pRows, $pCursor] = $this->snapshot($w['i'], $parent);
        [, $aCursor] = $this->snapshot($w['i'], $accountant);

        $res = $this->mobile('GET', $this->hostOf($w['i']), 'sync/changes?cursor=' . urlencode($pCursor), $parent)->assertOk();
        $this->assertSame('changed', $res->json('data.entities.dues.mode'));
        $this->assertSame([], $res->json('data.entities.dues.rows'), 'unchanged content: nothing sent');

        $paid = $pRows['dues'][0]['id'];
        $this->api('POST', $this->hostOf($w['i']), 'fees/collect', $w['accountant'],
            ['student_id' => $w['s2']->id, 'lines' => [['key' => $paid]], 'payment_method' => 'cash'])->assertCreated();

        $res = $this->mobile('GET', $this->hostOf($w['i']), 'sync/changes?cursor=' . urlencode($pCursor), $parent)->assertOk();
        $this->assertSame('full', $res->json('data.entities.dues.mode'));
        $this->assertNotContains($paid, $res->json('data.entities.dues.ids'), 'the paid line left the list');
        $this->assertNotContains($paid, array_column($res->json('data.entities.dues.rows'), 'id'));

        $res = $this->mobile('GET', $this->hostOf($w['i']), 'sync/changes?cursor=' . urlencode($aCursor), $accountant)->assertOk();
        $this->assertSame('full', $res->json('data.entities.cash_day.mode'));
        $this->assertNotSame('0.00', $res->json('data.entities.cash_day.rows.0.cash_in'));
        $this->assertSame('changed', $res->json('data.entities.expense_heads.mode'));
    }

    public function test_the_teacher_gets_no_money_and_a_module_switched_off_leaves_it_off(): void
    {
        $w = $this->world('dhanmondi');
        [$rows] = $this->snapshot($w['i'], $this->token($w, 'teacher'));
        foreach (['fee_categories', 'fee_structures', 'cash_day', 'expense_heads', 'dues'] as $e) $this->assertArrayNotHasKey($e, $rows);

        $w['i']->forceFill(['enabled_modules' => ['fees' => false, 'cashbook' => false, 'expenses' => false]])->save();
        [$rows] = $this->snapshot($w['i'], $this->token($w, 'accountant', self::UUID_B));
        $this->assertSame(['programs', 'batches', 'students', 'enrollments', 'notices'], array_keys($rows));
        [$rows] = $this->snapshot($w['i'], $this->token($w, 'parent', '8b3c4d5e-6f7a-4b8c-9d0e-2f3a4b5c6d7e'));
        $this->assertArrayNotHasKey('dues', $rows);
    }
}
