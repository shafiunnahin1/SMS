<?php

namespace Tests\Feature;

use App\Services\DepartmentRoutePermissionResolver;
use App\Support\{DepartmentPermissionKeys, DepartmentRouteCatalog};
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Tests\TestCase;

class DepartmentRouteInventoryTest extends TestCase
{
    public function test_code_owned_catalog_preserves_the_entire_approved_matrix_and_foundation_contract(): void
    {
        $approved = json_decode(file_get_contents(base_path('../docs/department-permission-contract.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertCount(297, DepartmentRouteCatalog::CAPTURED);
        $this->assertCount(22, DepartmentRouteCatalog::FOUNDATION);
        $this->assertSame($approved['routes'], DepartmentRouteCatalog::CAPTURED);
        $this->assertSame($approved['planned_foundation_routes'], DepartmentRouteCatalog::FOUNDATION);
        $counts = [];
        foreach (DepartmentRouteCatalog::CAPTURED as $entry) $counts[$entry['staff_mode']] = ($counts[$entry['staff_mode']] ?? 0) + 1;
        $this->assertEqualsCanonicalizing($approved['mode_counts'], $counts);
        foreach (DepartmentRouteCatalog::CAPTURED as $entry) {
            $this->assertSame('D90', $entry['approval']);
            $this->assertNotEmpty($entry['resource_scope']);
            foreach ($entry['permission_options'] as $key) $this->assertContains($key, DepartmentPermissionKeys::ALL);
        }
    }

    public function test_every_live_route_is_classified_and_captured_action_and_module_boundaries_still_match(): void
    {
        $resolver = app(DepartmentRoutePermissionResolver::class); $seen = [];
        foreach (\Illuminate\Support\Facades\Route::getRoutes()->getRoutes() as $route) {
            if (!str_starts_with($route->uri(), 'api/v1/')) continue;
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $key = $method.' '.$route->uri(); $seen[] = $key;
                $captured = collect(DepartmentRouteCatalog::CAPTURED)->first(fn ($e) => $e['uri'] === $route->uri() && in_array($method, explode('|', $e['method']), true));
                if ($captured && $captured['selector_variants']) {
                    $variant = $captured['selector_variants'][0];
                    $request = $this->request($route, $method, [$variant['selector'] => $variant['value']]);
                } else $request = $this->request($route, $method);
                $result = $resolver->resolve($request); $this->assertNotNull($result, $key);
                $this->assertArrayNotHasKey('allowed', $result);
                if (!$captured) continue;
                $this->assertSame($captured['action'], ltrim($route->getActionName(), '\\'), $key);
                $gates = array_values(array_filter(app('router')->gatherRouteMiddleware($route), fn ($m) => str_starts_with($m, 'App\\Http\\Middleware\\ModuleMiddleware:') || str_starts_with($m, 'App\\Http\\Middleware\\FeatureMiddleware:')));
                $expectedGates = $captured['current_module_feature_gates'];
                $this->assertSame($expectedGates, $gates, $key);
            }
        }
        $this->assertCount(count(array_unique($seen)), $seen, 'No duplicated method/URI silently shadows a rule');
        foreach (DepartmentRouteCatalog::CAPTURED as $entry) {
            foreach (array_diff(explode('|', $entry['method']), ['HEAD']) as $method) $this->assertContains($method.' '.$entry['uri'], $seen);
        }
    }

    public function test_each_selector_uses_only_exact_bound_path_values_and_preserves_principal_only_actions(): void
    {
        $resolver = app(DepartmentRoutePermissionResolver::class);
        foreach (DepartmentRouteCatalog::CAPTURED as $entry) {
            if (!$entry['selector_variants']) continue;
            $method = explode('|', $entry['method'])[0];
            foreach ($entry['selector_variants'] as $variant) {
                $route = new Route([$method], $entry['uri'], ['uses' => $entry['action'], 'controller' => $entry['action']]);
                $request = $this->request($route, $method, [$variant['selector'] => $variant['value']], [$variant['selector'] => 'override']);
                $resolved = $resolver->resolve($request); $this->assertNotNull($resolved, $entry['uri'].' '.$variant['value']);
                $this->assertSame($variant['principal_only'] ? null : $variant['permission'], $resolved['permission']);
                $this->assertSame($variant['principal_only'] ? 'principal_only' : 'exact_duty_permission', $resolved['resolved_mode']);
                $this->assertSame($variant['resource_scope'], $resolved['contract']['resource_scope']);
            }
            foreach ([null, 'unknown', '*', strtoupper($entry['selector_variants'][0]['value']), ['approve']] as $bad) {
                $variant = $entry['selector_variants'][0];
                $route = new Route([$method], $entry['uri'], ['uses' => $entry['action'], 'controller' => $entry['action']]);
                $request = $this->request($route, $method, [$variant['selector'] => $bad], [$variant['selector'] => $variant['value']]);
                $this->assertNull($resolver->resolve($request), $entry['uri']);
            }
        }
    }

    public function test_head_matches_get_but_unknown_routes_and_action_drift_fail_closed(): void
    {
        $resolver = app(DepartmentRoutePermissionResolver::class);
        foreach (DepartmentRouteCatalog::CAPTURED as $entry) {
            if ($entry['method'] !== 'GET|HEAD' || $entry['selector_variants']) continue;
            $route = new Route(['GET', 'HEAD'], $entry['uri'], ['uses' => $entry['action'], 'controller' => $entry['action']]);
            $get = $resolver->resolve($this->request($route, 'GET'));
            $this->assertNotNull($get, $entry['uri']);
            $this->assertSame($get, $resolver->resolve($this->request($route, 'HEAD')));
        }
        $unknown = new Route(['GET'], 'api/v1/not-approved', ['uses' => 'App\\Http\\Controllers\\DepartmentController@index']);
        $this->assertNull($resolver->resolve($this->request($unknown, 'GET')));
        $known = DepartmentRouteCatalog::CAPTURED[0];
        $drift = new Route(['GET'], $known['uri'], ['uses' => 'App\\Http\\Controllers\\DepartmentController@index']);
        $this->assertNull($resolver->resolve($this->request($drift, 'GET')));
        $this->assertNull($resolver->resolve(Request::create('/api/v1/programs')));
    }

    public function test_d158_exam_paper_link_routes_are_admin_and_teacher_and_match_live_routes(): void
    {
        $resolver = app(DepartmentRoutePermissionResolver::class);
        $this->assertCount(4, DepartmentRouteCatalog::D158);
        foreach (DepartmentRouteCatalog::D158 as $entry) {
            $roles = ['admin', 'teacher'];   // D158 (5) MCQ import; D299 EXG.5: paper links and the merit list too
            $this->assertSame(['D158', 'preserve_nonstaff_boundary', [], $roles], [$entry['approval'], $entry['staff_mode'], $entry['permission_options'], $entry['current_roles']]);
            $method = explode('|', $entry['method'])[0];
            $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())
                ->first(fn ($candidate) => $candidate->uri() === $entry['uri'] && in_array($method, $candidate->methods(), true));
            $this->assertNotNull($route, $method . ' ' . $entry['uri']);
            $this->assertSame($entry['action'], ltrim($route->getActionName(), '\\'));
            $this->assertSame('preserve_nonstaff_boundary', $resolver->resolve($this->request($route, $method))['resolved_mode']);
        }
    }

    public function test_d161_result_sms_routes_are_admin_and_teacher_and_match_live_routes(): void
    {
        $resolver = app(DepartmentRoutePermissionResolver::class);
        $this->assertCount(2, DepartmentRouteCatalog::D161);
        foreach (DepartmentRouteCatalog::D161 as $entry) {
            $this->assertSame(['D161', 'preserve_nonstaff_boundary', [], ['admin', 'teacher']], [$entry['approval'], $entry['staff_mode'], $entry['permission_options'], $entry['current_roles']]);   // D299 EXG.5: teachers send result SMS too
            $method = explode('|', $entry['method'])[0];
            $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->first(fn ($c) => $c->uri() === $entry['uri'] && in_array($method, $c->methods(), true));
            $this->assertNotNull($route, $method . ' ' . $entry['uri']);
            $this->assertSame($entry['action'], ltrim($route->getActionName(), '\\'));
            $this->assertSame('preserve_nonstaff_boundary', $resolver->resolve($this->request($route, $method))['resolved_mode']);
        }
    }

    public function test_d164_ai_assistant_routes_are_admin_and_teacher_and_match_live_routes(): void
    {
        $resolver = app(DepartmentRoutePermissionResolver::class);
        $this->assertCount(7, DepartmentRouteCatalog::D164);   // D168: the five own-chat routes moved to DepartmentRouteCatalog::D168
        foreach (DepartmentRouteCatalog::D164 as $entry) {
            // AI-P1.4: the head's review switch is admin-only; the review queue is the platform writers' / moderators' (central host)
            $roles = str_contains($entry['uri'], 'super/') ? ['super_admin'] : (str_contains($entry['uri'], 'writer/') ? ['content_moderator', 'content_writer', 'super_admin'] : (str_ends_with($entry['uri'], 'ai/settings') ? ['admin'] : ['admin', 'teacher', 'student', 'parent', 'accountant']));   // D166 AI-Q4: help for parents and accountants   // D165 ST.6: students chat too   // AI-P1.5: the Super Admin's settings and report
            $this->assertSame(['D164', 'preserve_nonstaff_boundary', [], $roles], [$entry['approval'], $entry['staff_mode'], $entry['permission_options'], $entry['current_roles']]);
            $method = explode('|', $entry['method'])[0];
            $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->first(fn ($c) => $c->uri() === $entry['uri'] && in_array($method, $c->methods(), true));
            $this->assertNotNull($route, $method . ' ' . $entry['uri']);
            $this->assertSame($entry['action'], ltrim($route->getActionName(), '\\'));
            $this->assertSame('preserve_nonstaff_boundary', $resolver->resolve($this->request($route, $method))['resolved_mode']);
        }
    }

    public function test_d165_learner_routes_are_public_or_student_and_match_live_routes(): void
    {
        $resolver = app(DepartmentRoutePermissionResolver::class);
        $this->assertCount(18, DepartmentRouteCatalog::D165);   // D168: deleting an own chat moved to DepartmentRouteCatalog::D168
        foreach (DepartmentRouteCatalog::D165 as $entry) {
            // ST.1: registration is public on the central host; the profile is the self-registered student's own
            $roles = str_contains($entry['uri'], 'public/learners') ? [] : (str_contains($entry['uri'], 'super/') ? ['super_admin'] : (str_contains($entry['uri'], 'ai/') ? ['admin', 'teacher', 'student', 'parent', 'accountant'] : ['student']));   // ST.6: deleting an own chat   // ST.2: the Super Admin's exam batches
            $this->assertSame(['D165', 'preserve_nonstaff_boundary', [], $roles], [$entry['approval'], $entry['staff_mode'], $entry['permission_options'], $entry['current_roles']]);
            $method = explode('|', $entry['method'])[0];
            $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->first(fn ($c) => $c->uri() === $entry['uri'] && in_array($method, $c->methods(), true));
            $this->assertNotNull($route, $method . ' ' . $entry['uri']);
            $this->assertSame($entry['action'], ltrim($route->getActionName(), '\\'));
            $this->assertSame('preserve_nonstaff_boundary', $resolver->resolve($this->request($route, $method))['resolved_mode']);
        }
    }

    public function test_d366_leave_routes_give_staff_nothing_and_match_live_routes(): void
    {
        $live = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->filter(fn ($c) => preg_match('#^api/v1/(teacher/leave/(?!\{id\}/application)|hr/leaves/cover-plan)#', $c->uri()) === 1);
        $this->assertCount($live->count(), DepartmentRouteCatalog::D366);
        foreach (DepartmentRouteCatalog::D366 as $entry) {
            $roles = str_contains($entry['uri'], 'teacher/') ? ['teacher'] : ['admin'];
            $this->assertSame(['D366', 'preserve_nonstaff_boundary', [], $roles], [$entry['approval'], $entry['staff_mode'], $entry['permission_options'], $entry['current_roles']]);
            $route = $live->first(fn ($c) => $c->uri() === $entry['uri']);
            $this->assertNotNull($route, $entry['uri']);
            $this->assertSame($entry['action'], ltrim($route->getActionName(), '\\'));
        }
    }

    public function test_d393_leave_papers_give_staff_nothing_and_match_live_routes(): void
    {
        $live = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->filter(fn ($c) => str_ends_with($c->uri(), '/application.pdf'));
        $this->assertCount($live->count(), DepartmentRouteCatalog::D393);
        foreach (DepartmentRouteCatalog::D393 as $entry) {
            $this->assertSame(['D393', 'preserve_nonstaff_boundary', [], [str_contains($entry['uri'], 'teacher/') ? 'teacher' : 'admin']], [$entry['approval'], $entry['staff_mode'], $entry['permission_options'], $entry['current_roles']]);
            $route = $live->first(fn ($c) => $c->uri() === $entry['uri']);
            $this->assertNotNull($route, $entry['uri']);
            $this->assertSame($entry['action'], ltrim($route->getActionName(), '\\'));
        }
    }

    public function test_d394_link_file_is_for_any_signed_in_person_and_opens_no_business(): void
    {
        $live = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->filter(fn ($c) => str_starts_with($c->uri(), 'api/v1/uploads/'))->values();
        $this->assertCount(1, $live);
        $this->assertCount(1, DepartmentRouteCatalog::D394);
        $entry = DepartmentRouteCatalog::D394[0];
        $this->assertSame(['D394', 'active_identity_self', [], []], [$entry['approval'], $entry['staff_mode'], $entry['permission_options'], $entry['current_roles']]);
        $this->assertSame([$entry['uri'], $entry['action']], [$live[0]->uri(), ltrim($live[0]->getActionName(), '\\')]);
        foreach (['auth:sanctum', 'host.user', 'password.fresh', 'throttle:link-file'] as $m) $this->assertContains($m, $live[0]->gatherMiddleware());
    }

    public function test_d390_teacher_routes_are_public_or_teacher_and_match_live_routes(): void
    {
        $live = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->filter(fn ($c) => preg_match('#^api/v1/(public/teacher-accounts|teacher/wallet)(/(?!gift)|$)#', $c->uri()) === 1);
        $this->assertCount($live->count(), DepartmentRouteCatalog::D390_TEACHER);
        foreach (DepartmentRouteCatalog::D390_TEACHER as $entry) {
            $roles = str_contains($entry['uri'], 'public/') ? [] : ['teacher'];
            $this->assertSame(['D390', 'preserve_nonstaff_boundary', [], $roles], [$entry['approval'], $entry['staff_mode'], $entry['permission_options'], $entry['current_roles']]);
            $method = explode('|', $entry['method'])[0];
            $route = $live->first(fn ($c) => $c->uri() === $entry['uri'] && in_array($method, $c->methods(), true));
            $this->assertNotNull($route, $method . ' ' . $entry['uri']);
            $this->assertSame($entry['action'], ltrim($route->getActionName(), '\\'));
        }
    }

    public function test_d390_gift_routes_give_staff_nothing_and_match_live_routes(): void
    {
        $live = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->filter(fn ($c) => preg_match('#^api/v1/.*/(gift(-coupons?)?|welcome-offers)(/|$)#', $c->uri()) === 1);
        $entries = [...DepartmentRouteCatalog::D390_GIFT, ...DepartmentRouteCatalog::D390_WELCOME];
        $this->assertCount($live->count(), $entries);
        foreach ($entries as $entry) {
            $this->assertSame(['D390', []], [$entry['approval'], $entry['permission_options']]);
            $route = $live->first(fn ($c) => $c->uri() === $entry['uri'] && in_array(explode('|', $entry['method'])[0], $c->methods(), true));
            $this->assertNotNull($route, $entry['uri']);
            $this->assertSame($entry['action'], ltrim($route->getActionName(), '\\'));
        }
    }

    public function test_d390_cash_routes_are_the_super_admins_and_match_live_routes(): void
    {
        $resolver = app(DepartmentRoutePermissionResolver::class);
        $live = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->filter(fn ($c) => str_starts_with($c->uri(), 'api/v1/super/wallet/cash'));
        $this->assertCount($live->count(), DepartmentRouteCatalog::D390);
        foreach (DepartmentRouteCatalog::D390 as $entry) {
            $this->assertSame(['D390', 'preserve_nonstaff_boundary', [], ['super_admin']], [$entry['approval'], $entry['staff_mode'], $entry['permission_options'], $entry['current_roles']]);
            $method = explode('|', $entry['method'])[0];
            $route = $live->first(fn ($c) => $c->uri() === $entry['uri'] && in_array($method, $c->methods(), true));
            $this->assertNotNull($route, $method . ' ' . $entry['uri']);
            $this->assertSame($entry['action'], ltrim($route->getActionName(), '\\'));
            $this->assertSame('preserve_nonstaff_boundary', $resolver->resolve($this->request($route, $method))['resolved_mode']);
        }
    }

    public function test_d391_update_routes_are_the_super_admins_and_match_live_routes(): void
    {
        $resolver = app(DepartmentRoutePermissionResolver::class);
        $live = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->filter(fn ($c) => str_starts_with($c->uri(), 'api/v1/super/qb/updates'));
        $this->assertCount($live->count(), DepartmentRouteCatalog::D391);
        foreach (DepartmentRouteCatalog::D391 as $entry) {
            $this->assertSame(['D391', 'preserve_nonstaff_boundary', [], ['super_admin']], [$entry['approval'], $entry['staff_mode'], $entry['permission_options'], $entry['current_roles']]);
            $method = explode('|', $entry['method'])[0];
            $route = $live->first(fn ($c) => $c->uri() === $entry['uri'] && in_array($method, $c->methods(), true));
            $this->assertNotNull($route, $method . ' ' . $entry['uri']);
            $this->assertSame($entry['action'], ltrim($route->getActionName(), '\\'));
            $this->assertSame('preserve_nonstaff_boundary', $resolver->resolve($this->request($route, $method))['resolved_mode']);
        }
    }

    public function test_d389_answer_routes_are_the_platforms_and_match_live_routes(): void
    {
        $resolver = app(DepartmentRoutePermissionResolver::class);
        $this->assertCount(3, DepartmentRouteCatalog::D389);
        foreach (DepartmentRouteCatalog::D389 as $entry) {
            $this->assertSame(['D389', 'preserve_nonstaff_boundary', [], ['content_moderator', 'content_writer', 'super_admin']], [$entry['approval'], $entry['staff_mode'], $entry['permission_options'], $entry['current_roles']]);
            $method = explode('|', $entry['method'])[0];
            $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->first(fn ($c) => $c->uri() === $entry['uri'] && in_array($method, $c->methods(), true));
            $this->assertNotNull($route, $method . ' ' . $entry['uri']);
            $this->assertSame($entry['action'], ltrim($route->getActionName(), '\\'));
            $this->assertSame('preserve_nonstaff_boundary', $resolver->resolve($this->request($route, $method))['resolved_mode']);
        }
    }

    public function test_d387_comment_routes_are_never_a_staff_duty_and_match_live_routes(): void
    {
        $resolver = app(DepartmentRoutePermissionResolver::class);
        $this->assertCount(13, DepartmentRouteCatalog::D387_COMMENTS);
        foreach (DepartmentRouteCatalog::D387_COMMENTS as $entry) {
            $roles = match (true) { str_contains($entry['uri'], '/super/') => ['super_admin'], str_contains($entry['uri'], '/student/') => ['student'], str_contains($entry['uri'], 'comment-') => ['admin'], default => ['admin', 'teacher'] };
            $this->assertSame(['D387', 'preserve_nonstaff_boundary', [], $roles], [$entry['approval'], $entry['staff_mode'], $entry['permission_options'], $entry['current_roles']]);
            $method = explode('|', $entry['method'])[0];
            $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->first(fn ($c) => $c->uri() === $entry['uri'] && in_array($method, $c->methods(), true));
            $this->assertNotNull($route, $method . ' ' . $entry['uri']);
            $this->assertSame($entry['action'], ltrim($route->getActionName(), '\\'));
            $this->assertSame('preserve_nonstaff_boundary', $resolver->resolve($this->request($route, $method))['resolved_mode']);
        }
    }

    public function test_d387_student_list_routes_are_the_students_own_and_match_live_routes(): void
    {
        $resolver = app(DepartmentRoutePermissionResolver::class);
        $this->assertCount(12, DepartmentRouteCatalog::D387);
        foreach (DepartmentRouteCatalog::D387 as $entry) {
            $this->assertSame(['D387', 'preserve_nonstaff_boundary', [], ['student']], [$entry['approval'], $entry['staff_mode'], $entry['permission_options'], $entry['current_roles']]);
            $method = explode('|', $entry['method'])[0];
            $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->first(fn ($c) => $c->uri() === $entry['uri'] && in_array($method, $c->methods(), true));
            $this->assertNotNull($route, $method . ' ' . $entry['uri']);
            $this->assertSame($entry['action'], ltrim($route->getActionName(), '\\'));
            $this->assertSame('preserve_nonstaff_boundary', $resolver->resolve($this->request($route, $method))['resolved_mode']);
        }
    }

    public function test_d166_help_article_routes_are_super_admin_or_head_and_match_live_routes(): void
    {
        $resolver = app(DepartmentRoutePermissionResolver::class);
        $this->assertCount(9, DepartmentRouteCatalog::D166);
        foreach (DepartmentRouteCatalog::D166 as $entry) {
            // AI-Q4 part 2: platform articles in the Super Admin panel; an institution's own wording by its head only
            $roles = str_contains($entry['uri'], 'super/') ? ['super_admin'] : ['admin'];
            $this->assertSame(['D166', 'preserve_nonstaff_boundary', [], $roles], [$entry['approval'], $entry['staff_mode'], $entry['permission_options'], $entry['current_roles']]);
            $method = explode('|', $entry['method'])[0];
            $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->first(fn ($c) => $c->uri() === $entry['uri'] && in_array($method, $c->methods(), true));
            $this->assertNotNull($route, $method . ' ' . $entry['uri']);
            $this->assertSame($entry['action'], ltrim($route->getActionName(), '\\'));
            $this->assertSame('preserve_nonstaff_boundary', $resolver->resolve($this->request($route, $method))['resolved_mode']);
        }
    }

    public function test_d168_own_chat_routes_admit_staff_as_own_identity_and_match_live_routes(): void
    {
        $resolver = app(DepartmentRoutePermissionResolver::class);
        $this->assertCount(6, DepartmentRouteCatalog::D168);
        foreach (DepartmentRouteCatalog::D168 as $entry) {
            // AI-Q4S: own chats only; staff get the help guide only; no department permission is needed to open one's own chat
            $this->assertSame(['D168', 'active_identity_self', [], ['admin', 'teacher', 'student', 'parent', 'accountant', 'institution_staff']],
                [$entry['approval'], $entry['staff_mode'], $entry['permission_options'], $entry['current_roles']]);
            $method = explode('|', $entry['method'])[0];
            $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->first(fn ($c) => $c->uri() === $entry['uri'] && in_array($method, $c->methods(), true));
            $this->assertNotNull($route, $method . ' ' . $entry['uri']);
            $this->assertSame($entry['action'], ltrim($route->getActionName(), '\\'));
            $this->assertSame('active_identity_self', $resolver->resolve($this->request($route, $method))['resolved_mode']);
        }
    }

    public function test_d169_student_view_routes_admit_staff_by_exact_key_and_match_live_routes(): void
    {
        $resolver = app(DepartmentRoutePermissionResolver::class);
        $this->assertCount(8, DepartmentRouteCatalog::D169);   // STW.2 reads + STW.3 admission + STW.5 attendance grants
        $keys = ['GET|HEAD api/v1/students' => 'staff.student.index', 'GET|HEAD api/v1/students/{id}' => 'staff.student.show',
            'GET|HEAD api/v1/students/{id}/enrollments' => 'staff.enrollment.for_student', 'POST api/v1/students' => 'staff.student.store'];
        foreach (DepartmentRouteCatalog::D169 as $entry) {
            if (str_contains($entry['uri'], 'attendance-')) {
                // STW.5: grants are the head's / class teacher's (no staff key); staff list only their own grants
                $own = $entry['uri'] === 'api/v1/staff/attendance-batches';
                $this->assertSame(['D169', $own ? 'active_identity_self' : 'preserve_nonstaff_boundary', [], $own ? ['institution_staff'] : ['admin', 'teacher']],
                    [$entry['approval'], $entry['staff_mode'], $entry['permission_options'], $entry['current_roles']]);
                $method = explode('|', $entry['method'])[0];
                $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->first(fn ($c) => $c->uri() === $entry['uri'] && in_array($method, $c->methods(), true));
                $this->assertNotNull($route, $method . ' ' . $entry['uri']);
                $this->assertSame($entry['action'], ltrim($route->getActionName(), '\\'));
                continue;
            }
            // STW.2: the same exact key as the approved D90 matrix; only the live roles gain institution_staff
            $captured = collect(DepartmentRouteCatalog::CAPTURED)->first(fn ($c) => $c['uri'] === $entry['uri'] && $c['method'] === $entry['method']);
            $this->assertSame([$captured['permission_options'], $captured['current_module_feature_gates']], [$entry['permission_options'], $entry['current_module_feature_gates']]);
            $this->assertSame(['D169', 'exact_duty_permission', [$keys[$entry['method'].' '.$entry['uri']]], ['admin', 'institution_staff']], [$entry['approval'], $entry['staff_mode'], $entry['permission_options'], $entry['current_roles']]);
            $method = explode('|', $entry['method'])[0];
            $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->first(fn ($c) => $c->uri() === $entry['uri'] && in_array($method, $c->methods(), true));
            $this->assertNotNull($route, $method . ' ' . $entry['uri']);
            $this->assertSame($entry['action'], ltrim($route->getActionName(), '\\'));
            $resolved = $resolver->resolve($this->request($route, $method));
            $this->assertSame(['exact_duty_permission', $keys[$entry['method'].' '.$entry['uri']], 'D169'], [$resolved['resolved_mode'], $resolved['permission'], $resolved['contract']['approval']]);
        }
    }

    public function test_d170_direct_activation_is_super_admin_only_and_matches_the_live_route(): void
    {
        $resolver = app(DepartmentRoutePermissionResolver::class);
        $this->assertCount(1, DepartmentRouteCatalog::D170);
        $entry = DepartmentRouteCatalog::D170[0];
        $this->assertSame(['D170', 'preserve_nonstaff_boundary', [], ['super_admin']], [$entry['approval'], $entry['staff_mode'], $entry['permission_options'], $entry['current_roles']]);
        $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->first(fn ($c) => $c->uri() === $entry['uri'] && in_array('POST', $c->methods(), true));
        $this->assertNotNull($route);
        $this->assertSame($entry['action'], ltrim($route->getActionName(), '\\'));
        $this->assertSame('preserve_nonstaff_boundary', $resolver->resolve($this->request($route, 'POST'))['resolved_mode']);
    }

    public function test_d162_marks_submission_route_is_admin_and_teacher_and_matches_the_live_route(): void
    {
        $resolver = app(DepartmentRoutePermissionResolver::class);
        $this->assertCount(1, DepartmentRouteCatalog::D162);
        $entry = DepartmentRouteCatalog::D162[0];
        $this->assertSame(['D162', 'preserve_nonstaff_boundary', [], ['admin', 'teacher']], [$entry['approval'], $entry['staff_mode'], $entry['permission_options'], $entry['current_roles']]);
        $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->first(fn ($c) => $c->uri() === $entry['uri'] && in_array('POST', $c->methods(), true));
        $this->assertNotNull($route, $entry['uri']);
        $this->assertSame($entry['action'], ltrim($route->getActionName(), '\\'));
        $this->assertSame('preserve_nonstaff_boundary', $resolver->resolve($this->request($route, 'POST'))['resolved_mode']);
    }

    public function test_d127_omr_form_routes_are_principal_only_and_match_live_routes(): void
    {
        $resolver = app(DepartmentRoutePermissionResolver::class);
        $this->assertCount(12, DepartmentRouteCatalog::D127);

        foreach (DepartmentRouteCatalog::D127 as $entry) {
            $this->assertSame(['D127', 'preserve_nonstaff_boundary', [], ['admin', 'teacher']], [
                $entry['approval'], $entry['staff_mode'], $entry['permission_options'], $entry['current_roles'],
            ]);
            foreach (array_diff(explode('|', $entry['method']), ['HEAD']) as $method) {
                $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())
                    ->first(fn ($candidate) => $candidate->uri() === $entry['uri'] && in_array($method, $candidate->methods(), true));
                $this->assertNotNull($route, $method . ' ' . $entry['uri']);
                $this->assertSame($entry['action'], ltrim($route->getActionName(), '\\'));
                $this->assertSame('preserve_nonstaff_boundary', $resolver->resolve($this->request($route, $method))['resolved_mode']);
            }
        }
    }

    public function test_d100_inventory_routes_match_live_routes_and_stay_principal_only(): void
    {
        $resolver = app(DepartmentRoutePermissionResolver::class);
        $this->assertCount(9, DepartmentRouteCatalog::D100);
        foreach (DepartmentRouteCatalog::D100 as $entry) {
            $this->assertSame(['D100', 'principal_only', [], ['accountant', 'admin']], [$entry['approval'], $entry['staff_mode'], $entry['permission_options'], $entry['current_roles']]);
            $this->assertStringStartsWith('api/v1/inventory/', $entry['uri']);
            foreach (array_diff(explode('|', $entry['method']), ['HEAD']) as $method) {
                $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === $entry['uri'] && in_array($method, $r->methods(), true));
                $this->assertNotNull($route, $method.' '.$entry['uri']);
                $this->assertSame($entry['action'], ltrim($route->getActionName(), '\\'));
                $result = $resolver->resolve($this->request($route, $method));
                // D102 (owner, Change-Request D102) amends D100 for exactly these routes: each now resolves to its own exact staff.inventory.* key
                $d102 = collect(DepartmentRouteCatalog::D102)->first(fn ($e) => $e['uri'] === $entry['uri'] && $e['action'] === $entry['action'] && $e['method'] === $entry['method']);
                $this->assertNotNull($d102, $method.' '.$entry['uri']);
                $this->assertSame(['D102', 'exact_duty_permission', $d102['permission_options'][0]], [$result['contract']['approval'] ?? null, $result['resolved_mode'] ?? null, $result['permission'] ?? 'missing'], $method.' '.$entry['uri']);
                $this->assertContains($d102['permission_options'][0], \App\Support\DepartmentPermissionKeys::D102);
            }
        }
        $this->assertCount(9, DepartmentRouteCatalog::D102);
        $this->assertCount(9, array_unique(array_merge(...array_column(DepartmentRouteCatalog::D102, 'permission_options'))), 'one distinct key per route');
        $this->assertSame([], array_values(array_intersect(\App\Support\DepartmentPermissionKeys::D102, \App\Support\DepartmentPermissionKeys::ALL)), 'D102 keys stay outside the sealed D90 list');
    }

    public function test_d94_teacher_index_overlay_is_exact_and_keeps_the_sealed_capture_unchanged(): void
    {
        $this->assertCount(297, DepartmentRouteCatalog::CAPTURED);
        $this->assertCount(1, DepartmentRouteCatalog::D94);
        $entry = DepartmentRouteCatalog::D94[0];
        $this->assertSame(['GET|HEAD', 'api/v1/teachers', 'D94', ['admin', 'institution_staff'], 'exact_duty_permission', ['staff.teacher.index']], [
            $entry['method'], $entry['uri'], $entry['approval'], $entry['current_roles'], $entry['staff_mode'], $entry['permission_options'],
        ]);

        $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())
            ->first(fn ($candidate) => $candidate->uri() === $entry['uri'] && in_array('GET', $candidate->methods(), true));
        $this->assertNotNull($route);
        $resolver = app(DepartmentRoutePermissionResolver::class);
        $get = $resolver->resolve($this->request($route, 'GET'));
        $head = $resolver->resolve($this->request($route, 'HEAD'));
        $this->assertSame(['D94', 'exact_duty_permission', 'staff.teacher.index'], [
            $get['contract']['approval'], $get['resolved_mode'], $get['permission'],
        ]);
        $this->assertSame($get, $head);
    }

    public function test_d101_teacher_advance_overlay_keeps_teacher_role_and_requires_own_payee_scope(): void
    {
        $this->assertCount(82, DepartmentRouteCatalog::D101);
        $entry = DepartmentRouteCatalog::D101[0];
        $this->assertSame(['GET|HEAD', 'api/v1/teacher/salary/advances', 'D101', ['teacher', 'institution_staff'], ['staff.salary_advance.mine']], [
            $entry['method'], $entry['uri'], $entry['approval'], $entry['current_roles'], $entry['permission_options'],
        ]);
        $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())
            ->first(fn ($candidate) => $candidate->uri() === $entry['uri'] && in_array('GET', $candidate->methods(), true));
        $this->assertNotNull($route);
        $this->assertContains('App\\Http\\Middleware\\ModuleMiddleware:hr_payroll', app('router')->gatherRouteMiddleware($route));
        $resolver = app(DepartmentRoutePermissionResolver::class);
        foreach (['GET', 'HEAD'] as $method) {
            $resolved = $resolver->resolve($this->request($route, $method));
            $this->assertSame(['D101', 'exact_duty_permission', 'staff.salary_advance.mine'], [
                $resolved['contract']['approval'], $resolved['resolved_mode'], $resolved['permission'],
            ]);
        }
    }

    public function test_d101_teacher_dashboard_overlay_keeps_teacher_role_and_requires_own_teacher_scope(): void
    {
        $entry = DepartmentRouteCatalog::D101[1];
        $this->assertSame(['GET|HEAD', 'api/v1/teacher/dashboard', 'D101', ['teacher', 'institution_staff'], ['staff.dashboard.teacher'], []], [
            $entry['method'], $entry['uri'], $entry['approval'], $entry['current_roles'], $entry['permission_options'], $entry['current_module_feature_gates'],
        ]);
        $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())
            ->first(fn ($candidate) => $candidate->uri() === $entry['uri'] && in_array('GET', $candidate->methods(), true));
        $this->assertNotNull($route);
        $this->assertContains('App\\Http\\Middleware\\RoleMiddleware:teacher,institution_staff', app('router')->gatherRouteMiddleware($route));
        foreach (['GET', 'HEAD'] as $method) {
            $resolved = app(DepartmentRoutePermissionResolver::class)->resolve($this->request($route, $method));
            $this->assertSame(['D101', 'exact_duty_permission', 'staff.dashboard.teacher'], [$resolved['contract']['approval'], $resolved['resolved_mode'], $resolved['permission']]);
        }
    }

    public function test_d101_accountant_dashboard_overlay_requires_exact_duty(): void
    {
        $entry = DepartmentRouteCatalog::D101[2];
        $this->assertSame(['GET|HEAD', 'api/v1/accountant/dashboard', 'D101', ['accountant', 'institution_staff'], ['staff.dashboard.accountant']], [
            $entry['method'], $entry['uri'], $entry['approval'], $entry['current_roles'], $entry['permission_options'],
        ]);
        $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())
            ->first(fn ($candidate) => $candidate->uri() === $entry['uri'] && in_array('GET', $candidate->methods(), true));
        $this->assertContains('App\\Http\\Middleware\\RoleMiddleware:accountant,institution_staff', app('router')->gatherRouteMiddleware($route));
        $resolved = app(DepartmentRoutePermissionResolver::class)->resolve($this->request($route, 'GET'));
        $this->assertSame(['D101', 'exact_duty_permission', 'staff.dashboard.accountant'], [$resolved['contract']['approval'], $resolved['resolved_mode'], $resolved['permission']]);
    }

    public function test_d101_sms_log_overlay_keeps_module_gate_and_requires_exact_duty(): void
    {
        $entry = DepartmentRouteCatalog::D101[3];
        $this->assertSame(['GET|HEAD', 'api/v1/sms-logs', 'D101', ['staff.sms_log.index']], [$entry['method'], $entry['uri'], $entry['approval'], $entry['permission_options']]);
        $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())
            ->first(fn ($candidate) => $candidate->uri() === $entry['uri'] && in_array('GET', $candidate->methods(), true));
        $middleware = app('router')->gatherRouteMiddleware($route);
        $this->assertContains('App\\Http\\Middleware\\ModuleMiddleware:sms', $middleware);
        $this->assertContains('App\\Http\\Middleware\\RoleMiddleware:admin,accountant,institution_staff', $middleware);
        $resolved = app(DepartmentRoutePermissionResolver::class)->resolve($this->request($route, 'GET'));
        $this->assertSame(['D101', 'exact_duty_permission', 'staff.sms_log.index'], [$resolved['contract']['approval'], $resolved['resolved_mode'], $resolved['permission']]);
    }

    public function test_d101_financial_report_overlay_resolves_only_reviewed_report_types(): void
    {
        $entry = DepartmentRouteCatalog::D101[4];
        $this->assertSame(['api/v1/accountant/reports/{type}', 'D101', 'conditional_report_type', ['accountant', 'institution_staff']], [$entry['uri'], $entry['approval'], $entry['staff_mode'], $entry['current_roles']]);
        $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())
            ->first(fn ($candidate) => $candidate->uri() === $entry['uri'] && in_array('GET', $candidate->methods(), true));
        $this->assertContains('App\\Http\\Middleware\\ModuleMiddleware:reports', app('router')->gatherRouteMiddleware($route));
        $resolver = app(DepartmentRoutePermissionResolver::class);
        foreach (['dues' => 'staff.report.dues', 'fees' => 'staff.report.fees'] as $type => $key) {
            $resolved = $resolver->resolve($this->request($route, 'GET', ['type' => $type]));
            $this->assertSame(['D101', 'exact_duty_permission', $key], [$resolved['contract']['approval'], $resolved['resolved_mode'], $resolved['permission']]);
        }
        $this->assertNull($resolver->resolve($this->request($route, 'GET', ['type' => 'students'])), 'an unreviewed report type resolves to nothing');
    }

    public function test_d101_salary_history_overlay_is_own_payee_and_keeps_module_gate(): void
    {
        $entry = DepartmentRouteCatalog::D101[5];
        $this->assertSame(['api/v1/hr/people/{type}/{id}/salary', 'D101', ['staff.salary_structure.history']], [$entry['uri'], $entry['approval'], $entry['permission_options']]);
        $this->assertStringContainsString('own payee only', $entry['resource_scope']);
        $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())
            ->first(fn ($candidate) => $candidate->uri() === $entry['uri'] && in_array('GET', $candidate->methods(), true));
        $this->assertContains('App\\Http\\Middleware\\ModuleMiddleware:hr_payroll', app('router')->gatherRouteMiddleware($route));
        $resolved = app(DepartmentRoutePermissionResolver::class)->resolve($this->request($route, 'GET'));
        $this->assertSame(['D101', 'exact_duty_permission', 'staff.salary_structure.history'], [$resolved['contract']['approval'], $resolved['resolved_mode'], $resolved['permission']]);
    }

    public function test_d101_attendance_overlay_is_own_batch_and_keeps_module_gate(): void
    {
        $keys = ['staff.attendance.index', 'staff.attendance.store', 'staff.attendance.report', 'staff.attendance.summary', 'staff.attendance.update'];
        $resolver = app(DepartmentRoutePermissionResolver::class);
        foreach ($keys as $offset => $key) {
            $entry = DepartmentRouteCatalog::D101[6 + $offset];
            $this->assertSame(['D101', ['admin', 'institution_staff', 'teacher'], [$key]], [$entry['approval'], $entry['current_roles'], $entry['permission_options']]);
            $this->assertStringStartsWith('D101 own active linked Teacher', $entry['resource_scope']);
            $method = explode('|', $entry['method'])[0];
            $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())
                ->first(fn ($candidate) => $candidate->uri() === $entry['uri'] && in_array($method, $candidate->methods(), true));
            $middleware = app('router')->gatherRouteMiddleware($route);
            $this->assertContains('App\\Http\\Middleware\\ModuleMiddleware:attendance', $middleware);
            $this->assertContains('App\\Http\\Middleware\\RoleMiddleware:admin,teacher,institution_staff', $middleware);
            $resolved = $resolver->resolve($this->request($route, $method));
            $this->assertSame(['D101', 'exact_duty_permission', $key], [$resolved['contract']['approval'], $resolved['resolved_mode'], $resolved['permission']]);
        }
    }

    public function test_d101_results_overlay_is_own_subject_and_keeps_module_gate(): void
    {
        $keys = ['staff.result.entry_sheet', 'staff.result.index', 'staff.result.bulk_store', 'staff.result.marksheet', 'staff.result.update'];
        $resolver = app(DepartmentRoutePermissionResolver::class);
        foreach ($keys as $offset => $key) {
            $entry = DepartmentRouteCatalog::D101[11 + $offset];
            $this->assertSame(['D101', [$key]], [$entry['approval'], $entry['permission_options']]);
            $this->assertContains('institution_staff', $entry['current_roles']);
            $this->assertStringStartsWith('D101 own active linked Teacher', $entry['resource_scope']);
            $method = explode('|', $entry['method'])[0];
            $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())
                ->first(fn ($candidate) => $candidate->uri() === $entry['uri'] && in_array($method, $candidate->methods(), true));
            $this->assertContains('App\\Http\\Middleware\\ModuleMiddleware:exams', app('router')->gatherRouteMiddleware($route));
            $resolved = $resolver->resolve($this->request($route, $method));
            $this->assertSame(['D101', 'exact_duty_permission', $key], [$resolved['contract']['approval'], $resolved['resolved_mode'], $resolved['permission']]);
        }
    }

    public function test_d101_question_bank_overlay_keeps_module_gate_and_leaves_spending_and_caps_admin_only(): void
    {
        $entries = array_slice(DepartmentRouteCatalog::D101, 16, 17);
        $uris = array_column($entries, 'uri');
        $this->assertNotContains('api/v1/question-bank/spending', $uris);
        $this->assertNotContains('api/v1/question-bank/caps', $uris);
        $resolver = app(DepartmentRoutePermissionResolver::class);
        foreach ($entries as $entry) {
            $this->assertStringStartsWith('api/v1/question-bank/', $entry['uri']);
            $this->assertSame(['D101', ['admin', 'institution_staff', 'teacher']], [$entry['approval'], $entry['current_roles']]);
            $method = explode('|', $entry['method'])[0];
            $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())
                ->first(fn ($candidate) => $candidate->uri() === $entry['uri'] && in_array($method, $candidate->methods(), true));
            $this->assertContains('App\\Http\\Middleware\\ModuleMiddleware:question_bank', app('router')->gatherRouteMiddleware($route));
            $resolved = $resolver->resolve($this->request($route, $method));
            $this->assertSame(['D101', 'exact_duty_permission', $entry['permission_options'][0]], [$resolved['contract']['approval'], $resolved['resolved_mode'], $resolved['permission']]);
        }
    }

    public function test_d101_money_overlay_keeps_module_gates_and_leaves_refunds_reopen_and_admin_fee_routes_closed(): void
    {
        $entries = array_slice(DepartmentRouteCatalog::D101, 33, 15);
        $uris = array_column($entries, 'uri');
        foreach (['api/v1/cashbook/{date}/reopen', 'api/v1/fees/categories', 'api/v1/fees/report'] as $closed) $this->assertNotContains($closed, $uris);
        $resolver = app(DepartmentRoutePermissionResolver::class);
        foreach ($entries as $entry) {
            $this->assertSame('D101', $entry['approval']);
            $this->assertContains('institution_staff', $entry['current_roles']);
            $method = explode('|', $entry['method'])[0];
            $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())
                ->first(fn ($candidate) => $candidate->uri() === $entry['uri'] && in_array($method, $candidate->methods(), true));
            $module = str_starts_with($entry['uri'], 'api/v1/expenses') ? 'expenses' : (str_starts_with($entry['uri'], 'api/v1/cashbook') ? 'cashbook' : 'fees');
            $this->assertContains('App\\Http\\Middleware\\ModuleMiddleware:'.$module, app('router')->gatherRouteMiddleware($route));
            $resolved = $resolver->resolve($this->request($route, $method));
            $this->assertSame(['D101', 'exact_duty_permission', $entry['permission_options'][0]], [$resolved['contract']['approval'], $resolved['resolved_mode'], $resolved['permission']]);
        }
    }

    private function request(Route $original, string $method, array $parameters = [], array $body = []): Request
    {
        $request = Request::create('/'.preg_replace('/\{[^}]+\}/', 'fixture', $original->uri()), $method, $body);
        $route = clone $original; $route->bind($request);
        foreach ($parameters as $key => $value) $route->setParameter($key, $value);
        $request->setRouteResolver(fn () => $route);
        return $request;
    }
}
