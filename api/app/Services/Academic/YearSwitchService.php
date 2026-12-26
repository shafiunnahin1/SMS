<?php

namespace App\Services\Academic;

use App\Models\{AcademicYear, Batch, Enrollment, YearStudent};
use App\Services\EnrollmentService;
use App\Support\Tenancy;
use Illuminate\Support\Facades\DB;

// D300 (4) AY.5: after the current academic year's end date the next year becomes current by itself; every waiting place of
// the current year that has its section becomes the enrollment (with its roll), and the student's earlier enrollment ends as
// "promoted". A place without a section keeps waiting and is taken on a later day, once its section is set.
class YearSwitchService
{
    /** One institution (inside Tenancy::as / each). Returns [switched, enrolled, waiting, failed] */
    public function run(): array
    {
        $out = ['switched' => false, 'enrolled' => 0, 'waiting' => 0, 'failed' => 0];
        if (!in_array(Tenancy::current()->institution_type, YearService::YEAR_TYPES, true)) return $out;

        $cur = AcademicYear::where('is_current', true)->first();
        if ($cur && $cur->end_date->lt(today())) {
            $next = AcademicYear::where('start_date', '>', $cur->start_date)->orderBy('start_date')->first();
            if ($next) {
                DB::transaction(function () use ($cur, $next) {
                    $cur->update(['is_current' => false]);
                    $next->update(['is_current' => true]);
                });
                \Illuminate\Support\Facades\Cache::forget('current_year:' . Tenancy::current()->id);   // AcademicYearMiddleware caches the current year
                $cur = $next;
                $out['switched'] = true;
            }
        }
        if (!$cur || $cur->start_date->gt(today())) return $out;

        app(YearStudentService::class)->syncYear($cur);   // D317 (D): only confirmed places become enrollments
        $places = YearStudent::where('academic_year_id', $cur->id)->whereIn('status', YearStudent::OPEN)->with('student')->orderBy('roll_no')->orderBy('id')->get();
        foreach ($places as $p) {
            if ($p->status === 'confirmed' && !$p->batch_id && ($only = $this->onlySection($cur, $p))) $p->update(['batch_id' => $only]);   // D334 NYA.5
            if ($p->status !== 'confirmed' || !$p->batch_id) { $out['waiting']++; continue; }
            try {
                DB::transaction(function () use ($p, $cur) {
                    $enrollments = app(EnrollmentService::class);
                    $old = Enrollment::where('student_id', $p->student_id)->whereIn('status', ['active', 'pending'])
                        ->where(fn ($q) => $q->where('academic_year_id', '!=', $cur->id)->orWhereNull('academic_year_id'))->get();
                    foreach ($old as $e) $enrollments->end($e, 'promoted', 'D300 year switch');
                    $e = $enrollments->enroll($p->student, Batch::findOrFail($p->batch_id), ['roll_no' => $p->roll_no, 'academic_year_id' => $cur->id,
                        'enrolled_at' => $cur->start_date->toDateString()]);
                    $p->update(['status' => 'active', 'enrollment_id' => $e->id]);
                });
                $out['enrolled']++;
            } catch (\Illuminate\Validation\ValidationException|\App\Exceptions\BusinessException $e) {
                $out['failed']++;   // e.g. a full section or a roll already taken; the place keeps waiting for a person to fix it
            }
        }
        return $out;
    }

    /** D334 NYA.5: the class (and group) has exactly one section in the year: that section's id, else null */
    private function onlySection(\App\Models\AcademicYear $year, YearStudent $p): ?int
    {
        $ids = Batch::where('academic_year_id', $year->id)->where('program_id', $p->program_id)
            ->when($p->group_id, fn ($q) => $q->where('group_id', $p->group_id))->limit(2)->pluck('id');
        return $ids->count() === 1 ? (int) $ids->first() : null;
    }
}
