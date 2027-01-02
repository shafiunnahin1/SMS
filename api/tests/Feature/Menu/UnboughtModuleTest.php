<?php

namespace Tests\Feature\Menu;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

// D285 (6) MNU.2: a module an institution has not bought is closed on the API for every role, not only hidden in the menu -
// every GET route behind `module:<key>` answers 403 module_disabled for each role it serves once that module is switched off.
class UnboughtModuleTest extends TestCase
{
    use RefreshDatabase;

    private const ROLES = ['admin', 'teacher', 'accountant', 'parent', 'student'];

    public function test_every_role_gets_403_from_a_switched_off_module(): void
    {
        $byRole = [];
        foreach (Route::getRoutes() as $r) {
            if (!in_array('GET', $r->methods(), true) || !str_starts_with($r->uri(), 'api/v1/')) continue;
            $mw = $r->gatherMiddleware();
            $module = null; $roles = [];
            foreach ($mw as $m) {
                if (is_string($m) && str_starts_with($m, 'module:')) $module = explode(',', substr($m, 7))[0];
                if (is_string($m) && str_starts_with($m, 'role:')) $roles = explode(',', substr($m, 5));
            }
            if (!$module) continue;
            foreach (array_intersect($roles, self::ROLES) as $role) $byRole[$role][$module] ??= preg_replace('/\{[^}]+\}/', '1', substr($r->uri(), 7));
        }
        foreach (self::ROLES as $role) $this->assertNotEmpty($byRole[$role] ?? [], "{$role} has module routes");

        $checked = 0; $wrong = [];
        foreach ($byRole as $role => $routes) {
            $i = $this->makeInstitution("mnu-{$role}");
            $user = $this->makeUser($i, $role);
            $i->update(['enabled_modules' => array_fill_keys(array_merge(array_keys($routes), ['student_reg']), false)]);
            foreach ($routes as $module => $path) {
                $res = $this->api('GET', $this->hostOf($i), $path, $user);
                if ($res->status() !== 403 || $res->json('error') !== 'module_disabled') $wrong[] = "{$role} {$module} GET {$path} -> {$res->status()} " . $res->json('error');
                $checked++;
            }
        }
        $this->assertSame([], $wrong);
        $this->assertGreaterThan(50, $checked);
    }
}
