<?php

namespace App\Services;

use App\Support\{DepartmentPermissionKeys, DepartmentRouteCatalog};
use Illuminate\Http\Request;
use Illuminate\Routing\Route;

/** Classification only. A descriptor never authorizes an actor or satisfies resource/module/D33 policy. */
class DepartmentRoutePermissionResolver
{
    /** every reviewed route entry, in lookup order (D168: the help guide reads the same list) */
    public static function entries(): array
    {
        return [...DepartmentRouteCatalog::D390, ...DepartmentRouteCatalog::D390_GIFT, ...DepartmentRouteCatalog::D390_WELCOME, ...DepartmentRouteCatalog::D390_TEACHER, ...DepartmentRouteCatalog::D366, ...DepartmentRouteCatalog::D394, ...DepartmentRouteCatalog::D393, ...DepartmentRouteCatalog::D391, ...DepartmentRouteCatalog::D389, ...DepartmentRouteCatalog::D387, ...DepartmentRouteCatalog::D387_COMMENTS, ...DepartmentRouteCatalog::D382, ...DepartmentRouteCatalog::D383, ...DepartmentRouteCatalog::D94, ...DepartmentRouteCatalog::D101, ...DepartmentRouteCatalog::D102, ...DepartmentRouteCatalog::D169, ...DepartmentRouteCatalog::D297, ...DepartmentRouteCatalog::CAPTURED, ...DepartmentRouteCatalog::D100, ...DepartmentRouteCatalog::D104, ...DepartmentRouteCatalog::D106, ...DepartmentRouteCatalog::D107, ...DepartmentRouteCatalog::D111, ...DepartmentRouteCatalog::D127, ...DepartmentRouteCatalog::D158, ...DepartmentRouteCatalog::D161, ...DepartmentRouteCatalog::D162, ...DepartmentRouteCatalog::D164, ...DepartmentRouteCatalog::D165, ...DepartmentRouteCatalog::D166, ...DepartmentRouteCatalog::D166_OCR, ...DepartmentRouteCatalog::D168, ...DepartmentRouteCatalog::D170, ...DepartmentRouteCatalog::D180, ...DepartmentRouteCatalog::D187, ...DepartmentRouteCatalog::D193, ...DepartmentRouteCatalog::D275, ...DepartmentRouteCatalog::D270, ...DepartmentRouteCatalog::D281, ...DepartmentRouteCatalog::D318, ...DepartmentRouteCatalog::D350, ...DepartmentRouteCatalog::D356, ...DepartmentRouteCatalog::D357];
    }

    public function resolve(Request $request): ?array
    {
        $route = $request->route();
        if (!$route instanceof Route) return null;
        foreach (self::entries() as $entry) {
            if ($route->uri() !== $entry['uri'] || !in_array($request->method(), explode('|', $entry['method']), true)) continue;
            // route:list omits a leading namespace separator that live fully-qualified routes may retain.
            if (ltrim($route->getActionName(), '\\') !== $entry['action']) return null;
            $mode = $entry['staff_mode'];
            $permission = null;
            if ($mode === 'exact_duty_permission') {
                if (count($entry['permission_options']) !== 1) return null;
                $permission = $entry['permission_options'][0];
            } elseif (in_array($mode, ['conditional_action', 'conditional_report_type'], true)) {
                foreach ($entry['selector_variants'] as $variant) {
                    // Path parameters only: body/query values cannot select or override a permission.
                    if ($route->parameter($variant['selector']) !== $variant['value']) continue;
                    $entry['resource_scope'] = $variant['resource_scope'];
                    $mode = $variant['principal_only'] ? 'principal_only' : 'exact_duty_permission';
                    $permission = $variant['principal_only'] ? null : $variant['permission'];
                    return $this->descriptor($entry, $mode, $permission);
                }
                return null;
            }
            return $this->descriptor($entry, $mode, $permission);
        }
        foreach (DepartmentRouteCatalog::FOUNDATION as $entry) {
            [$endpoint, $target] = explode(' -> ', $entry['route'], 2);
            [$method, $path] = explode(' ', $endpoint, 2);
            $matchesMethod = $request->method() === $method || ($method === 'GET' && $request->method() === 'HEAD');
            if (!$matchesMethod || $route->uri() !== 'api/v1'.$path) continue;
            if (class_basename($route->getActionName()) !== explode(' [', $target)[0]) return null;
            return ['source' => 'foundation', 'resolved_mode' => $entry['required_boundary'], 'permission' => null, 'contract' => $entry];
        }
        return null;
    }

    private function descriptor(array $entry, string $mode, ?string $permission): ?array
    {
        if ($permission !== null && !in_array($permission, DepartmentPermissionKeys::known(), true)) return null;
        return ['source' => 'captured', 'resolved_mode' => $mode, 'permission' => $permission, 'contract' => $entry];
    }
}
