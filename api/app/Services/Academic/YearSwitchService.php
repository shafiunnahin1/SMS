<?php

namespace App\Services\Academic;

use App\Exceptions\BusinessException;
use App\Models\{AcademicYear, Batch, Enrollment, Institution, YearStudent};
use App\Services\Admission\AdmissionCompletionService;
use App\Services\EnrollmentService;
use App\Support\Tenancy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// D300 (4) AY.5, D399 YR.1: after the current academic year's end date the next year becomes current by itself; every place whose
// promotion is given becomes the enrollment (with its main roll) and the student's earlier enrollment ends as "promoted". A place
// without a section goes to the whole-class list of its class, an unpaid admission fee stays a due. Who was not promoted stays.
class YearSwitchService
{
    public const WHOLE = ['name' => 'পুরো শ্রেণি', 'name_alt' => 'Whole class'];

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
        // D399: a year that was current before YR.1 waits until the admin has seen the numbers once
        if ($cur->needs_move_confirm) return ['waiting' => YearStudent::where('academic_year_id', $cur->id)->whereIn('status', YearStudent::OPEN)->count()] + $out;

        return $this->take($cur) + $out;
    }

    /** A promotion given after the year started moves the student at once (D399) */
    public function afterPromotion(AcademicYear $year, array $studentIds): void
    {
        $year = $year->fresh();
        if (!$year->is_current || $year->needs_move_confirm || $year->start_date->gt(today())) return;
        $this->take($year, studentIds: $studentIds);
    }

    /** Move what can move; each place in its own transaction, so one failure never stops the others */
    public function take(AcademicYear $year, ?int $programId = null, ?array $studentIds = null): array
    {
        $out = ['enrolled' => 0, 'waiting' => 0, 'failed' => 0];
        $ids = YearStudent::where('academic_year_id', $year->id)->whereIn('status', YearStudent::OPEN)
            ->when($programId, fn ($q) => $q->where('program_id', $programId))->when($studentIds !== null, fn ($q) => $q->whereIn('student_id', $studentIds))
            ->orderByRaw('roll_no IS NULL')->orderBy('roll_no')->orderBy('id')->pluck('id');   // a missing roll comes after every set one
        foreach ($ids as $id) {
            try {
                $moved = DB::transaction(fn () => $this->move($year, $id));
                if ($moved !== null) $out[$moved ? 'enrolled' : 'waiting']++;
            } catch (\Throwable $e) {
                $out['failed']++;
                $code = $this->code($e);
                if ($code === 'failed') \Illuminate\Support\Facades\Log::warning('year move failed', ['place' => $id, 'error' => $e::class]);   // no names, no message (G9)
                YearStudent::whereKey($id)->update(['move_error' => $code]);
            }
        }
        return $out;
    }

    /** true = moved (or joined with the enrollment made by hand), false = not its turn yet, null = taken by someone else meanwhile */
    private function move(AcademicYear $year, int $id): ?bool
    {
        Institution::whereKey(Tenancy::current()->id)->lockForUpdate()->value('id');
        $p = YearStudent::with(['student', 'program', 'year'])->whereKey($id)->whereIn('status', YearStudent::OPEN)->lockForUpdate()->first();
        if (!$p) return null;
        $places = app(YearStudentService::class);
        $p = $places->sync($p);
        $here = $this->enrollmentIn($year, $p->student_id);
        // enrolled by hand in this year already: joined, never enrolled twice; its roll stays as the section roll
        $byHand = $here && $here->status === 'active';
        if (!$byHand && $places->notReady($p) !== null) {
            if ($p->move_error) $p->update(['move_error' => null]);
            return false;
        }
        if (!$p->student || $p->student->status !== 'active') throw new BusinessException('student not active', 'student_not_active', 422);
        if ($here && (int) $here->program_id !== (int) $p->program_id) throw new BusinessException('enrolled in another class', 'other_class', 422);
        if ($p->program->has_groups && !$p->group_id) throw new BusinessException('group required', 'group_required', 422);

        $enrollments = app(EnrollmentService::class);
        $old = Enrollment::where('student_id', $p->student_id)->whereIn('status', ['active', 'pending'])->when($here, fn ($q) => $q->where('id', '!=', $here->id))->get();
        foreach ($old as $e) $enrollments->end($e, 'promoted', 'D300 year switch');
        if ($here) {
            if ($here->status === 'pending') app(AdmissionCompletionService::class)->activate($here);
            $roll = $p->roll_no ?? ($here->roll_no && !$this->rollTaken($p, (int) $here->roll_no) ? (int) $here->roll_no : $this->nextRoll($p));
            $e = $here;
        } else {
            $batch = $this->batchFor($year, $p);
            $roll = $p->roll_no ?? $this->nextRoll($p, $batch->own_rolls ? null : $batch);
            $e = $enrollments->enroll($p->student, $batch, ['roll_no' => $batch->own_rolls ? null : $roll,   // D399 YR.2: the section numbers its own
                 'academic_year_id' => $year->id, 'enrolled_at' => $year->start_date->toDateString()]);
        }
        $batch = Batch::find($e->batch_id);
        $p->update(['status' => 'active', 'move_error' => null, 'enrollment_id' => $e->id, 'roll_no' => $roll, 'batch_id' => $batch->whole_class ? null : $batch->id]);
        return true;
    }

    /** the student's active or pending enrollment of that year (its own year, else its section's) */
    public function enrollmentIn(AcademicYear $year, int $studentId): ?Enrollment
    {
        return Enrollment::where('student_id', $studentId)->whereIn('status', ['active', 'pending'])->where(fn ($q) => self::ofYear($q, $year))
            ->orderByRaw("status = 'active' DESC")->orderByDesc('id')->first();
    }

    public static function ofYear($q, AcademicYear $year)
    {
        return $q->where('academic_year_id', $year->id)
            ->orWhere(fn ($w) => $w->whereNull('academic_year_id')->whereIn('batch_id', Batch::where('academic_year_id', $year->id)->select('id')));
    }

    /** its section; else the whole-class list while somebody is in it; else the class's only section (D334); else the whole-class list */
    private function batchFor(AcademicYear $year, YearStudent $p): Batch
    {
        if ($p->batch_id && ($own = Batch::where('status', '!=', 'archived')->find($p->batch_id))) return $own;
        $whole = $this->sections($year, $p)->where('whole_class', true)->first();
        if (!$whole || !self::seated($whole)) {
            $only = $this->sections($year, $p)->where('whole_class', false)->where('status', '!=', 'archived')->limit(2)->get();
            if ($only->count() === 1) return $only->first();
        }
        return self::whole($year, $p->program_id, $p->program->has_groups ? $p->group_id : null);
    }

    /** the whole-class list of a class (and group) in a year, made when missing and open again when it was put away empty */
    public static function whole(AcademicYear $year, int $programId, ?int $groupId): Batch
    {
        $b = Batch::where('academic_year_id', $year->id)->where('program_id', $programId)->where('group_id', $groupId)->where('whole_class', true)->first()
            ?? Batch::create(self::WHOLE + ['academic_year_id' => $year->id, 'program_id' => $programId, 'group_id' => $groupId, 'max_capacity' => null, 'status' => 'running', 'whole_class' => true]);
        if ($b->status === 'archived') $b->update(['status' => 'running']);
        return $b;
    }

    public static function seated(Batch $b): bool
    {
        return Enrollment::where('batch_id', $b->id)->whereIn('status', ['active', 'pending'])->exists();
    }

    private function sections(AcademicYear $year, YearStudent $p)
    {
        return Batch::where('academic_year_id', $year->id)->where('program_id', $p->program_id)->when($p->group_id, fn ($q) => $q->where('group_id', $p->group_id));
    }

    private function others(YearStudent $p)
    {
        return YearStudent::where('academic_year_id', $p->academic_year_id)->where('program_id', $p->program_id)->where('group_id', $p->group_id)
            ->where('status', '!=', 'cancelled')->where('id', '!=', $p->id);
    }

    private function rollTaken(YearStudent $p, int $roll): bool { return $this->others($p)->where('roll_no', $roll)->exists(); }

    /** the next after the last main roll of the class (and group) - and after the last roll used in the list it joins */
    private function nextRoll(YearStudent $p, ?Batch $batch = null): int
    {
        $used = $batch ? (int) Enrollment::where('batch_id', $batch->id)->whereIn('status', ['active', 'pending'])->max('roll_no') : 0;
        return max((int) $this->others($p)->max('roll_no'), $used) + 1;
    }

    private function code(\Throwable $e): string
    {
        if ($e instanceof BusinessException) return mb_substr($e->errorCode, 0, 40);
        if ($e instanceof ValidationException) return isset($e->errors()['roll_no']) ? 'roll_taken' : (isset($e->errors()['batch_id']) ? 'section_full' : 'failed');
        return 'failed';
    }

    /**
     * What the admin sees on the year-end page (reads only). classes = per class (and group) of the new year: moved, ready, and who is
     * stuck and why; not_promoted = per present class the students without a promotion. SSC / HSC examinees are left out (D397).
     */
    public function report(AcademicYear $year): array
    {
        $places = app(YearStudentService::class);
        $row = fn ($s, $roll) => ['id' => $s?->id, 'student_id' => $s?->student_id, 'name' => $s?->user?->name, 'roll' => $roll];
        $all = YearStudent::where('academic_year_id', $year->id)->where('status', '!=', 'cancelled')->with(['student.user:id,name', 'program', 'group:id,name', 'year'])
            ->orderByRaw('roll_no IS NULL')->orderBy('roll_no')->orderBy('id')->get();
        $inYear = Enrollment::whereIn('status', ['active', 'pending'])->where(fn ($q) => self::ofYear($q, $year))->get(['id', 'student_id', 'status'])->groupBy('student_id');
        $order = \App\Models\Program::classOrder()->pluck('id')->flip();
        $waiting = collect();   // students with a place that still needs the promotion: listed with their present class
        $classes = $all->groupBy(fn ($p) => $p->program_id . ':' . ($p->group_id ?? 0))->map(function (Collection $ps) use ($places, $row, $inYear, $waiting) {
            $c = ['program' => ['id' => $ps[0]->program_id, 'name' => $ps[0]->program?->name], 'group' => $ps[0]->group?->name, 'moved' => 0, 'ready' => 0, 'stuck' => []];
            foreach ($ps as $p) {
                if (!in_array($p->status, YearStudent::OPEN, true)) { $c['moved']++; continue; }
                $byHand = ($inYear[$p->student_id] ?? collect())->contains('status', 'active');
                $why = $p->move_error ?? ($byHand ? null : $places->notReady($p));
                if ($why === null) $c['ready']++;
                elseif ($why === 'not_promoted') $waiting->push($p->student_id);
                else $c['stuck'][] = $row($p->student, $p->roll_no) + ['reason' => $why];
            }
            return $c;
        })->filter(fn ($c) => $c['moved'] || $c['ready'] || $c['stuck'])->sortBy(fn ($c) => $order[$c['program']['id']] ?? 9999)->values();

        $placed = $all->pluck('student_id')->diff($waiting)->flip();
        $left = self::unpromoted($year)->with(['student.user:id,name', 'program', 'batch'])->orderBy('roll_no')->orderBy('id')->get()
            ->filter(fn ($e) => !isset($placed[$e->student_id]) && !isset($inYear[$e->student_id]));
        $rows = $left->groupBy('program_id')->sortBy(fn ($g, $id) => $order[$id] ?? 9999)
            ->map(fn ($g) => ['program' => ['id' => $g[0]->program_id, 'name' => $g[0]->program?->name], 'students' => $g->map(fn ($e) => $row($e->student, $e->roll_no))->values()->all()])->values();
        return [
            'academic_year' => ['id' => $year->id, 'name' => $year->name], 'started' => $year->is_current && $year->start_date->lte(today()), 'needs_confirm' => (bool) $year->needs_move_confirm,
            'moved' => $classes->sum('moved'), 'ready' => $classes->sum('ready'), 'stuck' => $classes->sum(fn ($c) => count($c['stuck'])), 'not_promoted_count' => $left->count(),
            'classes' => $classes->all(), 'not_promoted' => $rows->all(),
        ];
    }

    /** active enrollments of an earlier year, without the final SSC / HSC classes (they are examinees, D397) */
    public static function unpromoted(AcademicYear $year)
    {
        return Enrollment::where('status', 'active')->whereHas('student', fn ($q) => $q->where('status', 'active'))
            ->whereNotIn('program_id', \App\Models\Program::whereIn('board_stage', ['ssc_final', 'hsc_final'])->select('id'))
            ->whereIn('batch_id', Batch::whereIn('academic_year_id', AcademicYear::where('start_date', '<', $year->start_date)->select('id'))->select('id'))
            ->where(fn ($q) => $q->whereNull('academic_year_id')->orWhere('academic_year_id', '!=', $year->id));
    }

    /** D399: the admin has seen how many will move; a different number now means the list must be looked at again */
    public function confirm(AcademicYear $year, int $seen): void
    {
        $year = $year->fresh();
        if (!$year->is_current || $year->start_date->gt(today())) throw new BusinessException('the year has not started', 'year_not_started', 422);
        if ($year->needs_move_confirm) {
            if ($this->report($year)['ready'] !== $seen) throw new BusinessException('the numbers changed', 'year_moves_changed', 409);
            $year->update(['needs_move_confirm' => false]);
            \App\Models\AuditLog::record('academic_year.moves_confirmed', $year, ['students' => $seen]);
        }
        $ids = YearStudent::where('academic_year_id', $year->id)->whereIn('status', YearStudent::OPEN)->distinct()->pluck('program_id');
        foreach ($ids as $id) \App\Jobs\MoveYearPlacesJob::dispatch($year->id, (int) $id, Tenancy::current()->id);
    }
}
