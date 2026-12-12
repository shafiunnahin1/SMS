<?php

namespace Tests\Feature\Billing;

use App\Services\ModuleGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D285 (6): the Super Admin's per-institution module page shows student_reg / staff_reg, and switching student_reg off closes the student pages
class ModuleSplitSuperTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_sees_and_switches_the_split(): void
    {
        $super = $this->makeUser(null, 'super_admin');
        $central = 'admin.' . config('tenancy.base_domain');
        $i = $this->makeInstitution('split-super');
        $keys = collect($this->api('GET', $central, "super/institutions/{$i->id}", $super)->assertOk()->json('data.modules'))->pluck('key');
        $this->assertContains('student_reg', $keys);
        $this->assertContains('staff_reg', $keys);
        $this->assertNotContains('students', $keys);

        $this->api('PUT', $central, "super/institutions/{$i->id}", $super, ['modules' => ['student_reg' => false]])->assertOk();
        $gate = app(ModuleGate::class);
        $this->assertFalse($gate->allows($i->fresh(), 'students'));
        $this->assertFalse($gate->allows($i->fresh(), 'enrollments'));
        $this->api('GET', $this->hostOf($i), 'students', $this->makeUser($i, 'admin'))->assertForbidden();
        $this->api('PUT', $central, "super/institutions/{$i->id}", $super, ['modules' => ['nope' => true]])->assertStatus(422);
    }
}
