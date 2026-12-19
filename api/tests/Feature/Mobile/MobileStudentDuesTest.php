<?php

namespace Tests\Feature\Mobile;

use App\Models\{Batch, FeeCategory, Program, Student};
use App\Services\{FeeService, StudentService};
use App\Support\Tenancy;
use Illuminate\Support\Facades\Queue;

// D279 (RM.2, mobile-app.md sections 4 and 16): GET /students/{id}/dues - one student's open dues on the admin's / accountant's
// phone, exactly the web's /fees/dues lines, with `as_of` and a content `hash`; other roles 403, another institution's student 404.
class MobileStudentDuesTest extends MobileTestCase
{
    private function world(string $slug): array
    {
        Queue::fake();
        $i = $this->makeInstitution($slug);
        $w = ['i' => $i];
        foreach (['admin', 'accountant', 'teacher', 'parent', 'student', 'institution_staff'] as $role) {
            $w[$role] = $this->user($i, $role, ['must_change_password' => false, 'email' => "{$role}@{$slug}.test"]);
        }
        Tenancy::as($i, function () use (&$w) {
            $p = Program::create(['name' => 'Class 6']);
            $a = Batch::create(['program_id' => $p->id, 'name' => 'A']);
            $w['s1'] = app(StudentService::class)->create(['name' => 'One', 'guardian_phone' => '01711000001'], $a, ['roll_no' => 1]);
            FeeCategory::create(['name' => 'Tuition', 'amount' => '600.00', 'frequency' => 'monthly', 'applicable_to' => 'all']);
        });
        return $w;
    }

    private function dues(array $w, string $role, int $studentId, string $uuid = self::UUID_A)
    {
        $token = $this->phoneToken($w['i'], "{$role}@{$w['i']->slug}.test", $uuid);
        return $this->mobile('GET', $this->hostOf($w['i']), "students/{$studentId}/dues", $token);
    }

    public function test_admin_and_accountant_get_exactly_the_web_dues(): void
    {
        $w = $this->world('dhanmondi');
        $web = $this->api('GET', $this->hostOf($w['i']), "fees/dues?student_id={$w['s1']->id}", $w['accountant'])->assertOk()->json('data');

        foreach (['admin' => self::UUID_A, 'accountant' => self::UUID_B] as $role => $uuid) {
            $res = $this->dues($w, $role, $w['s1']->id, $uuid)->assertOk();
            $data = $res->json('data');
            $this->assertNotEmpty($data['lines']);
            foreach (['student', 'lines', 'batches', 'total'] as $k) $this->assertSame($web[$k], $data[$k], "{$role}: {$k} as the web");
            $this->assertIsString($data['total'], 'money as a string');
            $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $data['hash']);
            $this->assertNotEmpty($data['as_of']);
            $this->assertStringNotContainsString('01711000001', $res->getContent(), 'no guardian number');
        }
    }

    public function test_the_hash_changes_only_when_the_dues_change(): void
    {
        $w = $this->world('dhanmondi');
        $first = $this->dues($w, 'accountant', $w['s1']->id)->json('data');
        $this->assertSame($first['hash'], $this->dues($w, 'accountant', $w['s1']->id, self::UUID_B)->json('data.hash'));

        $key = $first['lines'][0]['key'];
        $this->api('POST', $this->hostOf($w['i']), 'fees/collect', $w['accountant'],
            ['student_id' => $w['s1']->id, 'lines' => [['key' => $key]], 'payment_method' => 'cash'])->assertCreated();
        $after = $this->dues($w, 'accountant', $w['s1']->id)->json('data');
        $this->assertNotSame($first['hash'], $after['hash']);
        $this->assertNotContains($key, array_column($after['lines'], 'key'));
        $this->assertSame(Tenancy::as($w['i'], fn () => app(FeeService::class)->dueLines(Student::find($w['s1']->id))->pluck('key')->all()),
            array_column($after['lines'], 'key'));
    }

    public function test_other_roles_are_refused(): void
    {
        $w = $this->world('dhanmondi');
        $uuids = [self::UUID_A, self::UUID_B, '8b3c4d5e-6f7a-4b8c-9d0e-2f3a4b5c6d7e', '9c4d5e6f-7a8b-4c9d-8e0f-3a4b5c6d7e8f'];
        foreach (['teacher', 'parent', 'student', 'institution_staff'] as $n => $role) {
            $this->dues($w, $role, $w['s1']->id, $uuids[$n])->assertForbidden()->assertJsonPath('error', 'forbidden');
        }
    }

    public function test_another_institutions_student_is_404(): void
    {
        $w = $this->world('dhanmondi');
        $other = $this->world('mirpur');
        $this->dues($w, 'accountant', $other['s1']->id)->assertNotFound();
        $this->dues($w, 'accountant', 999999, self::UUID_B)->assertNotFound();
    }

    public function test_the_fees_module_off_closes_it(): void
    {
        $w = $this->world('dhanmondi');
        $w['i']->forceFill(['enabled_modules' => ['fees' => false]])->save();
        $this->dues($w, 'accountant', $w['s1']->id)->assertForbidden();
    }
}
