<?php

namespace Tests\Feature\Billing;

use App\Models\InstitutionModuleSubscription;
use App\Services\Billing\ModuleEntitlementService;
use App\Services\ModuleGate;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D285 PRC.2: students/enrollments bill and lock as student_reg; staff_reg is billed for types with salary; the paper/list modules are
// free and always on; hr_payroll needs staff_reg.
class ModuleSplitTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_registration_locks_the_student_pages_after_its_trial(): void
    {
        $i = $this->makeInstitution('split-school');
        $admin = $this->makeUser($i, 'admin');
        $host = $this->hostOf($i);
        $this->api('GET', $host, 'students', $admin)->assertOk();
        $svc = app(ModuleEntitlementService::class);
        $this->assertSame('trial', $svc->state($i, 'students'));
        $this->assertSame(1, Tenancy::as($i, fn () => InstitutionModuleSubscription::whereIn('module_key', ['students', 'enrollments', 'student_reg'])->count()));

        Tenancy::as($i, fn () => InstitutionModuleSubscription::where('module_key', 'student_reg')->update(['trial_ends_at' => now()->subDays(10)]));
        $this->assertSame('read_only', $svc->state($i, 'enrollments'));
        $this->api('GET', $host, 'students', $admin)->assertOk();   // reads still pass, nothing deleted
        $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name_bn' => 'ক'])->assertStatus(402)->assertJsonPath('error', 'module_read_only');
    }

    public function test_billable_keys_free_modules_and_companions(): void
    {
        $svc = app(ModuleEntitlementService::class);
        $school = $this->makeInstitution('split-s');
        $keys = array_keys($svc->all($school));
        foreach (['student_reg', 'staff_reg', 'hr_payroll', 'fees'] as $m) $this->assertContains($m, $keys, $m);
        foreach (['students', 'enrollments', 'admit_card', 'certificates', 'id_cards', 'notices', 'events', 'quiz', 'sms'] as $m) $this->assertNotContains($m, $keys, $m);
        $batch = $this->makeInstitution('split-b', 'private_batch');
        $this->assertContains('student_reg', array_keys($svc->all($batch)));
        $this->assertNotContains('staff_reg', array_keys($svc->all($batch)), 'no salary module, no staff registration bill');

        $gate = app(ModuleGate::class);
        foreach (['admit_card', 'certificates', 'notices', 'events', 'academic_calendar'] as $m) $this->assertTrue($gate->allows($school, $m), $m);
        $school->update(['enabled_modules' => ['events' => false]]);
        $this->assertFalse($gate->allows($school->fresh(), 'events'), 'a Super Admin override still wins');
        $this->assertFalse($gate->allows($this->makeInstitution('split-l', 'learners'), 'events'));
        $this->assertSame(['staff_reg'], config('subscriptions.requires.hr_payroll'));
    }
}
