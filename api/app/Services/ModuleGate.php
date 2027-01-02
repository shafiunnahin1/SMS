<?php

namespace App\Services;

use App\Models\Institution;

// One function, used everywhere (docs/modules/institution-types.md "Module Gate").
// D47: the plan step is gone - no plan decides whether a module is on (docs/PRICING-MODEL.md PM-1 re-specifies entitlements).
class ModuleGate
{
    /** D285 (1): students/enrollments follow `student_reg` (config subscriptions.aliases) */
    public static function canonical(string $module): string
    {
        return config("subscriptions.aliases.$module", $module);
    }

    /** Release gate; a D285 billing-only key (student_reg, staff_reg) ships with the module whose routes it bills (subscriptions.released_with) */
    public static function released(string $module): bool
    {
        $module = config("subscriptions.released_with.$module", $module);
        return in_array($module, config('release.modules', []), true);
    }

    /** D285: the modules a type is billed for - its list without the alias keys, plus each billing-only key whose route module it has */
    public static function billable(array $typeModules): array
    {
        $keys = array_diff($typeModules, array_keys(config('subscriptions.aliases', [])));
        foreach (config('subscriptions.released_with', []) as $key => $source) if (in_array($source, $typeModules, true)) array_unshift($keys, $key);
        return array_values(array_unique($keys));
    }

    public function allows(Institution $institution, string $module): bool
    {
        $billed = self::canonical($module);
        if ($billed !== $module) {
            // an old explicit Super Admin override on the alias key still counts when the new module has none
            $override = $institution->enabled_modules[$billed] ?? $institution->enabled_modules[$module] ?? null;
            if ($override !== null && self::released($module)) return (bool) $override;
            $module = $billed;
        }

        // 0. RELEASE GATE: a module this build has not shipped is off for EVERYONE - a Super Admin override cannot switch on code that does not exist.
        if (!self::released($module)) return false;

        // 1. Super Admin per-institution override always wins
        $override = $institution->enabled_modules[$module] ?? null;
        if ($override !== null) return (bool) $override;

        // 1b. D285 (2): a free module is on for every institution (not the learners type), whatever its type lists
        if (in_array($module, config('subscriptions.free_modules', []), true)
            && !in_array($institution->institution_type, config('subscriptions.exempt_types', []), true)) return true;

        // 2. Institution type must include the module
        $typeModules = self::billable(config("institution_types.{$institution->institution_type}.modules", []));
        if (!array_key_exists($module, config('subscriptions.released_with', []))) $typeModules = config("institution_types.{$institution->institution_type}.modules", []);
        if (!in_array($module, $typeModules, true)) return false;

        // 2b. OPT-IN modules are off until the institution turns them on (institutions.settings.opt_in_modules)
        if (in_array($module, config('institution_types.opt_in', []), true)
            && !in_array($module, $institution->settings['opt_in_modules'] ?? [], true)) return false;

        return true;
    }

    /** Non-module flags: custom_branding, custom_domain, custom_subdomain, white_label, whatsapp, two_factor */
    public function feature(Institution $institution, string $flag): bool
    {
        $override = $institution->enabled_modules[$flag] ?? null;
        if ($override !== null) return (bool) $override;
        return (bool) ($institution->plan?->features[$flag] ?? false);
    }

    /** List sent to the frontend in /bootstrap */
    public function enabledModules(Institution $institution): array
    {
        $all = collect(config('institution_types'))->except('opt_in')->pluck('modules')->flatten()->unique();
        return $all->filter(fn ($m) => $this->allows($institution, $m))->values()->all();
    }
}
