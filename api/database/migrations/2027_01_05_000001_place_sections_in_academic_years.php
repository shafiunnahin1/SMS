<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D300 (1) AY.1: school / college sections belong to an academic year. A school or college without any academic year
// gets the current calendar year (1 Jan - 31 Dec) as its current year; sections without a year are placed in the
// current year. Nothing is deleted; coaching / private batches are untouched (their batches stay without a year).
return new class extends Migration
{
    public function up(): void
    {
        $year = (int) now()->format('Y');
        foreach (DB::table('institutions')->whereIn('institution_type', ['school', 'college'])->pluck('id') as $id) {
            if (!DB::table('academic_years')->where('institution_id', $id)->exists()) {
                DB::table('academic_years')->insert(['institution_id' => $id, 'name' => (string) $year, 'start_date' => "{$year}-01-01",
                    'end_date' => "{$year}-12-31", 'is_current' => 1, 'created_at' => now()]);
            }
            $current = DB::table('academic_years')->where('institution_id', $id)->where('is_current', 1)->value('id');
            if ($current) DB::table('batches')->where('institution_id', $id)->whereNull('academic_year_id')->update(['academic_year_id' => $current]);
        }
    }

    public function down(): void
    {
        // data placement only; nothing to undo safely
    }
};
