<?php

namespace App\Traits;

// D400 (4) PRL.4: the excuse belongs to a late day. A row that is no longer late (corrected by hand, a card that came earlier) loses it, so a later
// "late" never inherits an old excuse.
trait ExcusesLateDay
{
    public const EXCUSE = ['late_excused_by', 'late_excused_at', 'late_excuse_reason'];

    protected static function bootExcusesLateDay(): void
    {
        static::saving(function ($row) {
            if ($row->status !== 'late' && $row->late_excused_at !== null) $row->forceFill(array_fill_keys(self::EXCUSE, null));
        });
    }

    public function lateExcused(): bool { return $this->status === 'late' && $this->late_excused_at !== null; }
}
