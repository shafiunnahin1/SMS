<?php

namespace App\Support;

use App\Models\Institution;

// D386 (1) HRS.1: the weekly holiday of the whole institution, entered in the academic calendar and kept in settings.hr.weekly_holidays
// (ISO days, 1 = Monday). Not set = no weekly holiday: nothing takes Friday by itself.
class WeeklyHoliday
{
    /** @return int[] */
    public static function days(?Institution $i = null): array
    {
        $days = data_get(($i ?? Tenancy::current())?->settings ?? [], 'hr.weekly_holidays');
        return is_array($days) ? array_values(array_map('intval', $days)) : [];
    }

    public static function on(string $date): bool
    {
        return in_array((int) date('N', strtotime($date)), self::days(), true);
    }
}
