<?php

namespace App\Services\Exams;

use App\Exceptions\BusinessException;
use App\Models\{AcademicYear, AuditLog, Batch, Enrollment, Exam, Program, Result};
use App\Services\Academic\YearService;
use App\Support\{Examinees, Tenancy};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// D397 (2), D398 BRD.2: whose students sit an exam - this year's, or an earlier year's who are still here (the SSC / HSC examinees).
// School and college only; a coaching centre or private batch keeps exams.academic_year_id empty. An exam of one section follows its section.
class ExamYears
{
    private ?Collection $years = null;
    private array $exams = [];

    private function on(): bool { return in_array(Tenancy::current()?->institution_type, YearService::YEAR_TYPES, true); }

    private function years(): Collection { return $this->years ??= AcademicYear::orderByDesc('start_date')->get()->keyBy('id'); }

    private function current(): ?AcademicYear { return $this->years()->firstWhere('is_current', true); }

    /** ['id', 'year', 'current', 'exam' => 'ssc' | 'hsc' | null]: exam = the year is over and the class is a final stage, so they are examinees */
    private function row(AcademicYear $y, int $programId): array
    {
        $stage = $this->exams[$programId] ??= (string) Program::whereKey($programId)->value('board_stage');
        return ['id' => $y->id, 'year' => $y->name, 'current' => (bool) $y->is_current,
            'exam' => Examinees::over($y) && in_array($stage, ['ssc_final', 'hsc_final'], true) ? explode('_', $stage)[0] : null];
    }

    /** for a new exam: this year's students first, then each earlier year whose students of the class are still active */
    public function offered(int $programId): array
    {
        $now = $this->on() ? $this->current() : null;
        if (!$now) return [];
        return $this->years()->filter(fn ($y) => $y->id === $now->id || ($y->start_date->lt($now->start_date)
            && Enrollment::where('program_id', $programId)->where('status', 'active')->whereIn('batch_id', Exam::sectionsOf($programId, $y->id))->exists()))
            ->map(fn ($y) => $this->row($y, $programId))->values()->all();
    }

    /** D398 (4): the section's own year; else the choice of the last exam of the class in its group; else this year's students */
    public function forNew(int $programId, ?int $groupId, ?int $batchId = null): ?int
    {
        if (!$this->on()) return null;
        if ($batchId) return Batch::whereKey($batchId)->value('academic_year_id');
        $offered = array_column($this->offered($programId), 'id');
        $last = $groupId ? Exam::where('exam_group_id', $groupId)->where('program_id', $programId)->whereNull('batch_id')->orderByDesc('id')->value('academic_year_id') : null;
        return in_array($last, $offered, true) ? $last : $this->current()?->id;
    }

    public function assertOffered(int $programId, ?int $batchId, int $yearId): void
    {
        $ids = $batchId ? [Batch::whereKey($batchId)->value('academic_year_id')] : array_column($this->offered($programId), 'id');
        if (!$this->on() || !in_array($yearId, $ids, true)) throw $this->refuse('exam_batch_not_offered', (string) Program::whereKey($programId)->value('name'));
    }

    /** what the exam pages write beside an exam; ['id' => null] = not known yet; null = nothing to say */
    public function shown(Exam $exam): ?array
    {
        if (!$this->on()) return null;
        $y = $exam->studentsYear;
        return $y ? $this->row($y, (int) $exam->program_id) : ($exam->batch_id ? null : ['id' => null]);
    }

    /** the exams whose batch is not known: an exam of one section only while its section has a year */
    private function unset($q)
    {
        return $q->whereNull('academic_year_id')->where(fn ($w) => $w->whereNull('batch_id')->orWhereIn('batch_id', Batch::whereNotNull('academic_year_id')->select('id')));
    }

    public function unsetCount(): int { return $this->on() && $this->years()->isNotEmpty() ? $this->unset(Exam::query())->count() : 0; }

    /** D398 (2): the exams to look at, newest first, each with the years its class has students of */
    public function listed(?int $groupId, ?int $examId): array
    {
        if (!$this->on()) return [];
        $exams = Exam::with(['program:id,name', 'batch', 'group:id,name', 'studentsYear'])
            ->when($examId, fn ($q) => $q->whereKey($examId))->when($groupId, fn ($q) => $q->where('exam_group_id', $groupId))
            ->when(!$examId && !$groupId, fn ($q) => $this->unset($q))
            ->orderByDesc('exam_group_id')->orderByDesc('start_date')->orderByDesc('id')->get();
        $marks = $this->marked($exams->modelKeys())->groupBy('exam_id');
        $options = [];
        return $exams->map(fn ($e) => ['id' => $e->id, 'name' => $e->name, 'program' => $e->program?->name, 'section' => $e->batch ? \App\Support\SectionName::short($e->batch) : null,
            'group' => $e->group ? ['id' => $e->group->id, 'name' => $e->group->name] : null, 'start_date' => $e->start_date?->toDateString(), 'end_date' => $e->end_date?->toDateString(), 'marks' => ($marks[$e->id] ?? collect())->count(),
            'academic_year_id' => $e->academic_year_id, 'options' => $e->batch?->academic_year_id ? [$this->row($this->years()[$e->batch->academic_year_id], $e->program_id)] : $options[$e->program_id] ??= $this->past((int) $e->program_id)])->all();
    }

    /** every academic year, up to the current one, that has or had students in the class */
    private function past(int $programId): array
    {
        $now = $this->current();
        return $this->years()->filter(fn ($y) => (!$now || $y->start_date->lte($now->start_date))
            && ($y->is_current || Enrollment::where('program_id', $programId)->whereIn('batch_id', Exam::sectionsOf($programId, $y->id))->exists()))
            ->map(fn ($y) => $this->row($y, $programId))->values()->all();
    }

    /** the students with a saved mark (or absent) of each exam */
    private function marked(array $examIds): Collection
    {
        return Result::whereIn('exam_id', $examIds)->where(fn ($q) => $q->whereNotNull('marks_obtained')->orWhereNotNull('component_marks')->orWhere('is_absent', true))
            ->distinct()->toBase()->get(['exam_id', 'student_id']);
    }

    /** D398 (2)(3): all of the exams or none; refused when a student with a saved mark was never in the class in that year */
    public function set(array $examIds, int $yearId): void
    {
        $year = AcademicYear::findOrFail($yearId);
        DB::transaction(function () use ($examIds, $year) {
            $exams = Exam::whereIn('id', $examIds)->lockForUpdate()->get();
            abort_if($exams->count() !== count($examIds), 404);
            $marks = $this->marked($examIds)->groupBy('exam_id');
            foreach ($exams as $e) {
                $own = $e->batch_id ? Batch::whereKey($e->batch_id)->value('academic_year_id') : null;
                if (!$this->on() || !in_array($year->id, $own ? [$own] : array_column($this->past((int) $e->program_id), 'id'), true)) throw $this->refuse('exam_batch_not_offered', $e->name);
                $with = ($marks[$e->id] ?? collect())->pluck('student_id');
                // of any status: who has left since is outside either way and keeps the mark
                $in = Enrollment::where('program_id', $e->program_id)->whereIn('batch_id', Exam::sectionsOf((int) $e->program_id, $year->id))->whereIn('student_id', $with)->pluck('student_id');
                if ($n = $with->diff($in)->count()) throw $this->refuse('exam_batch_marks_outside', $e->name, $n);
                if ((int) $e->academic_year_id === $year->id) continue;
                $old = $e->academic_year_id;
                $e->update(['academic_year_id' => $year->id]);
                AuditLog::record('exam.batch_set', $e, ['from' => $old, 'to' => $year->id]);
            }
        });
    }

    private function refuse(string $code, string $exam, int $n = 0): BusinessException
    {
        return new BusinessException(__("errors.$code", ['exam' => $exam, 'students' => $n]), $code, 422, ['exam' => $exam, 'students' => $n]);
    }
}
