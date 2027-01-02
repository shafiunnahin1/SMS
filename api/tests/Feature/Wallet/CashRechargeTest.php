<?php

namespace Tests\Feature\Wallet;

use App\Models\{AuditLog, CashBookClosing, Expense, Institution, SmsCreditTransaction, Student, User, UserWallet, UserWalletTransaction};
use App\Services\Learner\LearnerRegistrationService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

// D390 (1) GIFT.1: cash handed over is credited at once, one time for one press; found without choosing an institution; a mistake is
// put right by one reverse row; only the institution's own wallet writes an expense, method cash.
class CashRechargeTest extends TestCase
{
    use RefreshDatabase;

    private string $central;
    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->central = config('tenancy.central_domains')[0];
        $this->super = $this->makeUser(null, 'super_admin');
    }

    private function student(Institution $i, string $code, string $name, array $more = [], bool $active = true): User
    {
        return Tenancy::as($i, function () use ($i, $code, $name, $more, $active) {
            $u = User::create(['institution_id' => $i->id, 'name' => $name, 'username' => $code, 'password' => 'Secret@1234', 'role' => 'student', 'is_active' => $active]);
            Student::create(['user_id' => $u->id, 'student_id' => $code, 'status' => 'active'] + $more);
            return $u;
        });
    }

    private function find(string $q): array { return $this->api('GET', $this->central, 'super/wallet/cash/find?q=' . urlencode($q), $this->super)->assertOk()->json('data.rows'); }

    private function give(string $wallet, int $id, string $amount, ?string $key = null, ?string $note = null)
    {
        return $this->api('POST', $this->central, 'super/wallet/cash', $this->super, ['key' => $key ?? (string) Str::uuid(), 'wallet' => $wallet, 'id' => $id, 'amount' => $amount, 'note' => $note]);
    }

    private function back(string $wallet, int $row, string $amount)
    {
        return $this->api('POST', $this->central, "super/wallet/cash/{$wallet}/{$row}/reverse", $this->super, ['amount' => $amount, 'reason' => 'wrong person']);
    }

    private function balance(User $u): string { return (string) UserWallet::anyInstitution()->where('user_id', $u->id)->value('balance'); }

    public function test_every_match_is_shown_by_id_name_or_mobile_without_choosing_an_institution(): void
    {
        [$a, $b] = [$this->makeInstitution('casha'), $this->makeInstitution('cashb')];
        $one = $this->student($a, '1025', 'Rima Test', ['guardian_phone' => '01700000001']);
        $two = $this->student($b, '1025', 'Karim Test', ['father_phone' => '01700000001']);
        $off = $this->student($a, '1026', 'Rima Closed', [], false);

        $rows = $this->find('১০২৫');
        $this->assertEqualsCanonicalizing([[$one->id, '1025', 'Casha'], [$two->id, '1025', 'Cashb']], array_map(fn ($r) => [$r['id'], $r['student_id'], $r['institution']], $rows));
        $this->assertEqualsCanonicalizing([$one->id, $two->id], array_column($this->find('+8801700000001'), 'id'), 'every child on one mobile');
        $byName = $this->find('Rima');
        $this->assertSame([[$one->id, true], [$off->id, false]], array_map(fn ($r) => [$r['id'], $r['open']], $byName));
        $this->assertSame([['institution', $a->id]], array_map(fn ($r) => [$r['wallet'], $r['id']], $this->find('casha')));
        $this->assertSame([], $this->find('100%'));
        $this->api('GET', $this->central, 'super/wallet/cash/find?q=1', $this->super)->assertStatus(422);
    }

    public function test_a_self_registered_student_is_found_by_mobile_only(): void
    {
        $home = LearnerRegistrationService::institution();
        [$on, $pending] = Tenancy::as($home, fn () => [
            User::create(['institution_id' => $home->id, 'name' => 'Learner One', 'phone' => '01700000009', 'password' => 'Secret@1234', 'role' => 'student', 'is_active' => true]),
            User::create(['institution_id' => $home->id, 'name' => 'Learner Two', 'phone' => '01700000010', 'password' => 'Secret@1234', 'role' => 'student', 'is_active' => false])]);
        $this->assertSame([$on->id], array_column($this->find('01700000009'), 'id'));
        $this->assertSame([], $this->find('Learner'), 'neither by name nor their platform institution');
        $this->assertSame([], $this->find('01700000010'), 'the mobile was never proved');
        $this->give('student', $on->id, '50')->assertOk();
        $this->assertSame('50.00', $this->balance($on));
        $this->give('institution', $home->id, '50')->assertNotFound();
        $row = $this->api('GET', $this->central, 'super/wallet/cash', $this->super)->assertOk()->json('data.0');
        $this->assertSame([true, null, '50.00', '50.00'], [$row['learner'], $row['institution'], $row['amount'], $row['balance']]);
    }

    public function test_a_student_gets_the_cash_once_is_told_and_it_is_no_expense(): void
    {
        $i = $this->makeInstitution('cashs');
        $u = $this->student($i, '7', 'Student Seven');
        $key = (string) Str::uuid();
        $first = $this->give('student', $u->id, '120.50', $key, 'by hand')->assertOk()->json('data');
        $this->assertSame($first, $this->give('student', $u->id, '120.50', strtoupper($key))->assertOk()->json('data'));
        $this->give('student', $u->id, '500', $key)->assertStatus(409)->assertJsonPath('error', 'cash_already_written');
        $this->assertSame('120.50', $this->balance($u));
        $row = UserWalletTransaction::anyInstitution()->sole();
        $this->assertSame(['recharge', '120.50', "cash:{$key}", $this->super->id, $i->id], [$row->type, $row->amount, $row->reference, $row->created_by, $row->institution_id]);
        $this->assertSame(0, Expense::anyInstitution()->count());
        $this->assertSame(1, $u->notifications()->count());
        $this->assertStringContainsString('120.50', json_encode($u->notifications()->first()->data));
        $listed = $this->api('GET', $this->central, 'super/wallet/cash', $this->super)->json('data');
        $this->assertCount(1, $listed);
        $this->assertSame(['Student Seven', '7', 'Cashs', 'by hand', null, 'super_admin'], [$listed[0]['name'], $listed[0]['student_id'], $listed[0]['institution'], $listed[0]['note'], $listed[0]['reversed'], $listed[0]['by']]);
    }

    public function test_the_institutions_cash_is_its_cash_expense_and_the_reverse_undoes_both(): void
    {
        $i = $this->makeInstitution('cashi');
        $admin = $this->makeUser($i, 'admin');
        $key = (string) Str::uuid();
        $row = $this->give('institution', $i->id, '1000', $key)->assertOk()->json('data.id');
        $this->give('institution', $i->id, '1000', $key)->assertOk();
        $this->assertSame('1000.00', (string) $i->fresh()->sms_balance);
        $this->assertSame(1, $admin->notifications()->count());
        $this->back('institution', $row, '1000')->assertOk();
        $this->back('institution', $row, '1000')->assertStatus(409)->assertJsonPath('error', 'cash_reversed');
        $this->assertSame('0.00', (string) $i->fresh()->sms_balance);
        $rows = Expense::anyInstitution()->orderBy('id')->get();
        $this->assertSame([['SN-LMS Software Bill', '1000.00', 'cash', 'wallet', null], ['SN-LMS Software Bill', '-1000.00', 'cash', 'wallet', $rows[0]->id]],
            $rows->map(fn ($e) => [$e->category, $e->amount, $e->payment_method, $e->source, $e->reversal_of_id])->all());
        $this->assertSame([['purchase', '1000.00'], ['adjustment', '-1000.00']], SmsCreditTransaction::anyInstitution()->orderBy('id')->get()->map(fn ($t) => [$t->type, $t->amount])->all());
        $this->assertSame(['wallet.cash_recharged', 'wallet.cash_reversed'], AuditLog::anyInstitution()->where('model', 'CashRecharge')->orderBy('id')->pluck('action')->all());
        $this->assertSame('1000.00', $this->api('GET', $this->central, 'super/wallet/cash', $this->super)->json('data.0.reversed'));
        $this->assertSame(2, $admin->notifications()->count());
    }

    public function test_no_more_is_taken_back_than_was_given_or_than_the_wallet_holds(): void
    {
        $i = $this->makeInstitution('cashr');
        $u = $this->student($i, '9', 'Student Nine');
        $row = $this->give('student', $u->id, '100')->json('data.id');
        $this->back('student', $row, '100.01')->assertStatus(422)->assertJsonPath('error', 'cash_reverse_range');
        $this->back('student', $row, '0')->assertStatus(422);
        Tenancy::as($i, fn () => app(\App\Services\Wallet\StudentWalletService::class)->move($u, 'purchase', -7000, 'spent', null));
        $this->back('student', $row, '100')->assertStatus(422)->assertJsonPath('error', 'cash_reverse_balance');
        $this->assertSame('30.00', $this->balance($u));
        $this->back('student', $row, '30')->assertOk();
        $this->assertSame('0.00', $this->balance($u));
        $spent = UserWalletTransaction::anyInstitution()->where('reference', 'spent')->value('id');
        $this->back('student', $spent, '1')->assertNotFound();
        $this->back('institution', $row, '1')->assertNotFound();
        $this->back('teacher', $row, '1')->assertNotFound();
    }

    public function test_a_closed_cash_day_takes_no_cash_and_nothing_is_half_written(): void
    {
        $i = $this->makeInstitution('cashc');
        $admin = $this->makeUser($i, 'admin');
        Tenancy::as($i, fn () => CashBookClosing::create(['date' => now()->toDateString(), 'revision' => 1, 'status' => 'closed', 'opening_cash' => '0.00', 'cash_in' => '0.00', 'cash_out' => '0.00',
            'expected_closing' => '0.00', 'counted_cash' => '0.00', 'difference' => '0.00', 'closed_by' => $admin->id, 'closed_at' => now()]));
        $this->give('institution', $i->id, '10')->assertStatus(409)->assertJsonPath('error', 'day_closed');
        $this->assertSame([0, 0, '0.00'], [Expense::anyInstitution()->count(), SmsCreditTransaction::anyInstitution()->count(), (string) $i->fresh()->sms_balance]);
    }

    public function test_only_the_super_admin_and_only_a_students_wallet(): void
    {
        $i = $this->makeInstitution('cashx');
        [$admin, $teacher] = [$this->makeUser($i, 'admin'), $this->makeUser($i, 'teacher')];
        $this->api('GET', $this->central, 'super/wallet/cash', $admin)->assertStatus(403);
        $this->give('student', $teacher->id, '10')->assertNotFound();
        $this->give('student', $this->super->id, '10')->assertNotFound();
        $u = $this->student($i, '5', 'Student Five');
        foreach (['0', '-5', '1.234', 'x', '600000'] as $bad) $this->give('student', $u->id, $bad)->assertStatus(422);
        $this->assertSame(0, UserWalletTransaction::anyInstitution()->count());
    }
}
