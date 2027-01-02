<?php

namespace App\Services\Presence;

use App\Models\{Institution, PresenceNetwork, StaffMember};
use App\Support\Tenancy;

// D383 (2), (13): the institution's own choices, in institutions.settings.presence. A start time not set falls back to the one of the
// attendance devices; none = nobody is late.
class PresenceSettings
{
    public const MODES = ['off', 'trial', 'on'];
    public const DEFAULTS = ['mode' => 'off', 'teacher_start' => null, 'staff_start' => null, 'late_minutes' => 10, 'away_minutes' => 15, 'browser' => false];

    public function all(?Institution $i = null): array
    {
        $i ??= Tenancy::current();
        return array_replace(self::DEFAULTS, array_intersect_key((array) data_get($i->settings, 'presence', []), self::DEFAULTS));
    }

    public function mode(): string { return $this->all()['mode']; }

    /** 'HH:MM' or null; with a date the special hours of that date come first (D386 (2)), else the regular start */
    public function start(string $type, ?array $settings = null, ?string $date = null): ?string
    {
        $at = ($date ? app(\App\Services\Calendar\Hours::class)->on($type, $date)['start'] : null) ?? ($settings ?? $this->all())[$type . '_start'] ?? null;
        $at ??= data_get(Tenancy::current()->settings, 'devices.staff_start');
        return is_string($at) && preg_match('/^\d{2}:\d{2}$/', $at) ? $at : null;
    }

    /** what is still needed before it can be switched on @return string[] */
    public function missing(array $settings, array $weekly): array
    {
        $out = [];
        if (!$weekly) $out[] = 'weekly_holidays';
        if (!$this->start('teacher', $settings)) $out[] = 'teacher_start';
        if (!$this->start('staff', $settings) && StaffMember::where('status', '!=', 'inactive')->exists()) $out[] = 'staff_start';
        if (!PresenceNetwork::active()->exists()) $out[] = 'network';
        return $out;
    }
}
