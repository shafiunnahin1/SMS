<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

// D397 (2), D398 BRD.2: whose students sit an exam. Filled for the exams of schools and colleges only where it is certain:
// 1. an exam of one section: the section's year; 2. marks: the one year of everybody who has a mark, as they were at the time of the exam;
// 3. no marks and over before the current year began: the year of its date. Every other exam stays empty, works as before and is listed for the admin.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', fn (Blueprint $t) => $t->unsignedBigInteger('academic_year_id')->nullable()->after('batch_id'));
        $this->fill();
    }

    public function fill(): void
    {
        foreach (DB::table('institutions')->whereIn('institution_type', ['school', 'college'])->pluck('id') as $inst) {
            $years = DB::table('academic_years')->where('institution_id', $inst)->orderBy('start_date')->get()->keyBy('id');
            if ($years->isEmpty()) continue;
            $current = $years->firstWhere('is_current', 1);
            $batches = DB::table('batches')->where('institution_id', $inst)->pluck('academic_year_id', 'id');
            DB::table('exams')->where('institution_id', $inst)->whereNull('academic_year_id')->orderBy('id')->chunkById(200, function ($exams) use ($inst, $years, $current, $batches) {
                foreach ($exams as $e) {
                    $year = $e->batch_id ? ($batches[$e->batch_id] ?? null) : $this->yearOf($e, $inst, $years, $current, $batches);
                    // updated_at stays: nothing the phones show has changed
                    if ($year && isset($years[$year])) DB::table('exams')->where('id', $e->id)->update(['academic_year_id' => $year, 'updated_at' => $e->updated_at]);
                }
            });
        }
    }

    private function yearOf(object $e, int $inst, $years, ?object $current, $batches): ?int
    {
        $day = substr((string) ($e->end_date ?? $e->start_date ?? $e->created_at), 0, 10);
        $students = DB::table('results')->where('institution_id', $inst)->where('exam_id', $e->id)
            ->where(fn ($q) => $q->whereNotNull('marks_obtained')->orWhereNotNull('component_marks')->orWhere('is_absent', 1))->distinct()->pluck('student_id');
        if ($students->isEmpty()) {
            if (!$current || (!$e->end_date && !$e->start_date) || $day >= $current->start_date) return null;
            return $years->first(fn ($y) => $y->start_date <= $day && $y->end_date >= $day)?->id;
        }
        $rows = DB::table('enrollments')->where('institution_id', $inst)->where('program_id', $e->program_id)->whereIn('student_id', $students)->where('status', '!=', 'pending')
            ->get(['student_id', 'batch_id', 'enrolled_at', 'left_at'])->groupBy('student_id');
        $found = null;
        foreach ($students as $sid) {
            $in = ($rows[$sid] ?? collect())->map(fn ($r) => ['year' => $batches[$r->batch_id] ?? null, 'from' => $r->enrolled_at, 'left' => $r->left_at])
                ->filter(fn ($r) => $r['year'] && isset($years[$r['year']]) && $years[$r['year']]->start_date <= $day);
            if ($in->pluck('year')->unique()->count() > 1) $in = $in->filter(fn ($r) => $r['from'] <= $day && (!$r['left'] || $r['left'] >= $day));   // the same class twice: where the student was then
            $own = $in->pluck('year')->unique()->values();
            if ($own->count() !== 1 || ($found && $found !== (int) $own[0])) return null;
            $found = (int) $own[0];
        }
        return $found;
    }

    public function down(): void
    {
        Schema::table('exams', fn (Blueprint $t) => $t->dropColumn('academic_year_id'));
    }
};
