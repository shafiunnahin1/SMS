<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D397 BRD.1: schools and colleges - the empty board stage of classes 9-12 and the empty SSC / HSC session of their enrollments, by the
// rules of EnrollmentService::sessionLabel (D349). What is set already is never changed. Every query names its institution.
// down() keeps them: a filled value cannot be told from one set by hand.
return new class extends Migration
{
    private const STAGES = [9 => 'ssc_first', 10 => 'ssc_final', 11 => 'hsc_first', 12 => 'hsc_final'];

    public function up(): void
    {
        foreach (DB::table('institutions')->whereIn('institution_type', ['school', 'college'])->orderBy('id')->pluck('id') as $tenant) {
            foreach (self::STAGES as $n => $stage) {
                DB::table('programs')->where('institution_id', $tenant)->where('numeric_name', $n)->whereNull('board_stage')->update(['board_stage' => $stage]);
            }
            $stages = DB::table('programs')->where('institution_id', $tenant)->whereNotNull('board_stage')->pluck('board_stage', 'id');
            if ($stages->isEmpty()) continue;
            $years = DB::table('academic_years')->where('institution_id', $tenant)->pluck('start_date', 'id');
            $sections = DB::table('batches')->where('institution_id', $tenant)->pluck('academic_year_id', 'id');
            // the first-stage classes first: a final-stage class keeps the label of the first one
            foreach (['first', 'final'] as $part) {
                $ids = $stages->filter(fn ($s) => str_ends_with($s, "_{$part}"))->keys();
                DB::table('enrollments')->where('institution_id', $tenant)->whereIn('program_id', $ids)->whereNull('session_label')->orderBy('id')
                    ->chunkById(500, function ($rows) use ($tenant, $stages, $years, $sections, $part) {
                        foreach ($rows as $e) {
                            $exam = explode('_', $stages[$e->program_id])[0];
                            $start = $years[$e->academic_year_id ?? $sections[$e->batch_id] ?? 0] ?? $e->enrolled_at;
                            $y = (int) substr((string) ($part === 'first' && $exam === 'hsc' ? $e->enrolled_at : $start), 0, 4);
                            $label = $part === 'first' ? self::label($y) : (DB::table('enrollments')->where('institution_id', $tenant)->where('student_id', $e->student_id)->whereNotNull('session_label')
                                ->whereIn('program_id', $stages->filter(fn ($s) => $s === "{$exam}_first")->keys())->where('id', '<', $e->id)->orderByDesc('id')->value('session_label') ?? self::label($y - 1));
                            DB::table('enrollments')->where('institution_id', $tenant)->where('id', $e->id)->whereNull('session_label')->update(['session_label' => $label]);
                        }
                    });
            }
        }
    }

    public function down(): void {}

    private static function label(int $y): string { return $y . '-' . substr((string) ($y + 1), -2); }
};
