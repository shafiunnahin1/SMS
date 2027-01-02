<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\{BatchTeacher, Enrollment, Exam, ExamSubject, Result, Student, Subject, Teacher, User};
use App\Support\AdminPanel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// Step 4.5 (docs/modules/grading.md "Revision 6.3", academic-structure.md "Exams"): an exam of a program (or of one batch),
// its exam_subjects created from the program's subjects, who sits it, who may enter which marks, and the marksheet numbers.
// Grades are computed only by ResultService::score().
class ExamService
{
    public function __construct(private ResultService $results) {}

    /** New exam + one exam_subjects row per subject of the program (full/pass from the subject) */
    public function create(array $data): Exam
    {
        // D297 (2)(3): inside a group only one of its classes; only the chosen subjects (default all)
        if (!empty($data['exam_group_id'])) app(\App\Services\Exams\ExamGroupService::class)->assertProgram((int) $data['exam_group_id'], (int) $data['program_id']);
        $chosen = $data['subject_ids'] ?? null;
        unset($data['subject_ids']);
        // D397 (2), D398 (4) BRD.2: whose students sit it; null given on purpose (an imported old exam) stays
        if (!array_key_exists('academic_year_id', $data)) $data['academic_year_id'] = app(\App\Services\Exams\ExamYears::class)->forNew((int) $data['program_id'], $data['exam_group_id'] ?? null, $data['batch_id'] ?? null);
        return DB::transaction(function () use ($data, $chosen) {
            $exam = Exam::create($data + ['status' => 'upcoming', 'exam_type' => 'term']);
            Subject::where('program_id', $exam->program_id)->when($chosen, fn ($q) => $q->whereIn('id', $chosen))->orderBy('id')->get()->values()->each(fn ($s, $i) => ExamSubject::create([
                'exam_id' => $exam->id, 'subject_id' => $s->id, 'full_marks' => $s->full_marks ?? 100, 'pass_marks' => $s->pass_marks ?? 33, 'sort_order' => $i,
            ]));
            return $exam;
        });
    }

    /**
     * D297 (3) EXG.1, D340 (1)(2)(5): take a subject out of an exam. A draft, a submission state, an empty row or a linked paper never
     * blocks it; real marks (a mark or an absent) need $confirm and go with it; a published exam is admin only and always needs $confirm.
     * An exam keeps at least one subject.
     */
    public function removeSubject(Exam $exam, int $subjectId, ?User $user = null, bool $confirm = false): void
    {
        $es = ExamSubject::where('exam_id', $exam->id)->where('subject_id', $subjectId)->firstOrFail();
        $marks = $this->markCount($exam, $subjectId);
        $this->assertDeletable($exam, $user, $marks, $confirm, 'subject_has_marks');
        if (ExamSubject::where('exam_id', $exam->id)->count() <= 1) throw new BusinessException('last subject', 'last_exam_subject', 422);
        $routine = app(\App\Services\Notifications\Announcer::class)->examRoutine($exam);   // D365 PUSH.3
        DB::transaction(function () use ($exam, $es, $marks) {
            Result::where('exam_id', $exam->id)->where('subject_id', $es->subject_id)->delete();
            \App\Models\ExamPaper::where('exam_subject_id', $es->id)->delete();               // the paper stays in the question bank
            \App\Models\ExamMarkSubmission::where('exam_subject_id', $es->id)->delete();
            $es->delete();
            \App\Models\AuditLog::record('exam.subject_removed', $exam, ['subject_id' => $es->subject_id, 'marks' => $marks, 'published' => $exam->status === 'published']);
        });
        if ($routine !== null) app(\App\Services\Notifications\Announcer::class)->examRoutineSaved($exam, $routine);
    }

    /** D340 (1)(2)(3)(5): delete an exam (also one class's exam inside a group) with what hangs on it; same rules as removeSubject */
    public function delete(Exam $exam, ?User $user = null, bool $confirm = false): void
    {
        $marks = $this->markCount($exam);
        $this->assertDeletable($exam, $user, $marks, $confirm, 'in_use');
        DB::transaction(function () use ($exam, $marks) {
            app(\App\Services\Notifications\Announcer::class)->examCancelled($exam);   // D365 PUSH.3
            $ids = ExamSubject::where('exam_id', $exam->id)->pluck('id');
            \App\Models\ExamPaper::whereIn('exam_subject_id', $ids)->delete();
            \App\Models\ExamMarkSubmission::whereIn('exam_subject_id', $ids)->delete();
            Result::where('exam_id', $exam->id)->delete();
            \App\Models\ExamResultSms::where('exam_id', $exam->id)->delete();          // the SMS bill stays in sms_logs
            \App\Models\ExamSeatPlan::where('exam_id', $exam->id)->delete();
            ExamSubject::where('exam_id', $exam->id)->delete();
            \App\Models\AuditLog::record('exam.deleted', $exam, ['marks' => $marks, 'published' => $exam->status === 'published']);
            $exam->delete();
        });
    }

    /** D340 (4): delete saved marks of one subject (all, or only $studentIds); returns how many rows went */
    public function deleteMarks(Exam $exam, ExamSubject $es, ?array $studentIds, ?User $user = null): int
    {
        if ($exam->status === 'published' && !AdminPanel::isHead($user)) throw new BusinessException('exam is published', 'exam_published', 422);
        return DB::transaction(function () use ($exam, $es, $studentIds) {
            $n = Result::where('exam_id', $exam->id)->where('subject_id', $es->subject_id)->when($studentIds !== null, fn ($q) => $q->whereIn('student_id', $studentIds))->delete();
            \App\Models\AuditLog::record('exam.marks_deleted', $exam, ['subject_id' => $es->subject_id, 'marks' => $n, 'published' => $exam->status === 'published']);
            return $n;
        });
    }

    /** D340 (1): saved marks that count - a mark, parts or an absent; an empty draft row does not */
    public function markCount(Exam $exam, ?int $subjectId = null): int
    {
        return Result::where('exam_id', $exam->id)->when($subjectId, fn ($q) => $q->where('subject_id', $subjectId))
            ->where(fn ($q) => $q->whereNotNull('marks_obtained')->orWhereNotNull('component_marks')->orWhere('is_absent', true))->count();
    }

    /** D340 (2)(5): published = admin only and always confirmed; real marks need a confirmation (the refusal says how many) */
    private function assertDeletable(Exam $exam, ?User $user, int $marks, bool $confirm, string $code): void
    {
        $published = $exam->status === 'published';
        if ($published && $user !== null && !AdminPanel::isHead($user)) throw new BusinessException('exam is published', 'exam_published', 422);
        if (($marks > 0 || $published) && !$confirm) throw new BusinessException('marks would be deleted', $code, 422, ['marks' => $marks, 'published' => $published]);
    }

    public function publish(Exam $exam): Exam
    {
        if (!Result::where('exam_id', $exam->id)->exists()) throw new BusinessException('no marks yet', 'no_results', 422);
        if (\App\Support\GradingScale::incomplete()) throw new BusinessException('fill the grade ranges first', 'grading_incomplete', 422);   // D214 MAD.4
        $exam->update(['status' => 'published']);
        \App\Jobs\AnnounceResultJob::dispatch('exam', $exam->id, (int) \App\Support\Tenancy::current()->id)->afterCommit();   // D365 BELL.1
        return $exam;
    }

    /** D338 (3): the question kinds every institution has; any other part is the institution's own kind */
    public const PART_KINDS = ['mcq', 'short', 'knowledge', 'comprehension', 'application', 'higher', 'cq', 'practical'];

    /** Edit the exam's subjects (schedule, full/pass marks, components). A changed scale re-grades the marks already saved. */
    public function updateSubjects(Exam $exam, array $rows): Collection
    {
        $this->assertOpen($exam);
        $routine = app(\App\Services\Notifications\Announcer::class)->examRoutine($exam);   // D365 PUSH.3
        $allowed = Subject::where('program_id', $exam->program_id)->pluck('id')->all();
        $own = collect($rows)->flatMap(fn ($r) => $r['components'] ?? [])->reject(fn ($c) => in_array($c['key'], self::PART_KINDS, true))->pluck('label')->all();
        $out = DB::transaction(function () use ($exam, $rows, $allowed) {
            foreach ($rows as $i => $r) {
                if (!in_array((int) $r['subject_id'], $allowed, true)) throw new BusinessException('subject not in program', 'not_in_program', 422);
                $components = !empty($r['components']) ? array_values($r['components']) : null;
                if ($components && abs(array_sum(array_column($components, 'full')) - (float) $r['full_marks']) > 0.001) {
                    throw new BusinessException('components must add up to the full marks', 'components_total', 422, ['full' => $r['full_marks']]);
                }
                $es = ExamSubject::firstOrNew(['exam_id' => $exam->id, 'subject_id' => (int) $r['subject_id']]);
                $es->fill([
                    'full_marks' => $r['full_marks'], 'pass_marks' => $r['pass_marks'], 'components' => $components,
                    'exam_date' => $r['exam_date'] ?? null, 'start_time' => $r['start_time'] ?? null, 'end_time' => $r['end_time'] ?? null,
                    'room' => $r['room'] ?? null, 'sort_order' => $r['sort_order'] ?? $i,
                ]);
                if (array_key_exists('entry_deadline', $r)) $es->entry_deadline = $r['entry_deadline'];   // D197 AAD.6: kept when a client does not send it
                $rescale = $es->exists && $es->isDirty(['full_marks', 'pass_marks', 'components']);
                if ($rescale && $components) $this->assertSplittable($exam, $es);
                $es->save();
                if ($rescale) $this->regrade($exam, $es);
            }
            return $this->subjectsOf($exam);
        });
        app(\App\Services\Notifications\Announcer::class)->examRoutineSaved($exam, $routine);
        if ($own) app(InstitutionSettings::class)->rememberPartKinds(\App\Support\Tenancy::current(), $own);   // D338 (4): only once saved
        return $out;
    }

    public function subjectsOf(Exam $exam): Collection
    {
        return ExamSubject::where('exam_id', $exam->id)->with(['subject:id,name,teacher_id,is_optional,group_id,religion', 'subject.groupLinks'])->orderBy('sort_order')->orderBy('id')->get();
    }

    /** null = every batch of the exam; [] = none; [ids] = only those batches (a batch subject teacher) */
    public function batchesFor(User $user, Exam $exam, int $subjectId): ?array
    {
        if ($user->role === 'admin') return null;
        $teacher = Teacher::where('user_id', $user->id)->first();
        if (!$teacher) return [];
        if ((int) Subject::whereKey($subjectId)->value('teacher_id') === $teacher->id) return null;
        return BatchTeacher::where('teacher_id', $teacher->id)->where('subject_id', $subjectId)
            ->when($exam->batchIds(), fn ($q, $ids) => $q->whereIn('batch_id', $ids))->pluck('batch_id')->map(fn ($v) => (int) $v)->all();
    }

    /** Active enrollments that sit this exam subject (an optional subject: only who chose it), roll order */
    public function sitters(Exam $exam, ExamSubject $es, ?array $batchIds = null): Collection
    {
        return $this->sittersQuery($exam, $es, $batchIds)
            ->when($es->subject?->religion, fn ($q, $rel) => $q->whereHas('student', fn ($s) => $s->where('religion', $rel)))   // D314: a religion subject is sat by that religion only
            ->with(['student:id,student_id,user_id', 'student.user:id,name', 'batch:id,name'])
            ->orderBy('batch_id')->orderByRaw('roll_no IS NULL')->orderBy('roll_no')->orderBy('id')->get();
    }

    /** D314: of a religion subject, how many would sit it but have no religion set (0 for any other subject) */
    public function religionUnset(Exam $exam, ExamSubject $es, ?array $batchIds = null): int
    {
        if (!$es->subject?->religion) return 0;
        return $this->sittersQuery($exam, $es, $batchIds)->whereHas('student', fn ($s) => $s->where(fn ($w) => $w->whereNull('religion')->orWhereNotIn('religion', \App\Support\Religion::KEYS)))->count();
    }

    private function sittersQuery(Exam $exam, ExamSubject $es, ?array $batchIds)
    {
        return $exam->enrollments()
            ->when($batchIds !== null, fn ($q) => $q->whereIn('batch_id', $batchIds))
            ->when($es->subject?->is_optional, fn ($q) => $q->where('optional_subject_id', $es->subject_id))
            ->when($es->subject?->groupIds() ?: null, fn ($q, $g) => $q->whereHas('batch', fn ($b) => $b->whereIn('group_id', $g)));   // D296 GRP.3, D308: a group subject is sat by its groups only
    }

    /** Save a subject's marks for students who sit it (and, for a teacher, are in their batches) */
    public function saveMarks(Exam $exam, ExamSubject $es, array $rows, ?array $batchIds): Collection
    {
        $this->assertOpen($exam);
        $sitting = $this->sitters($exam, $es, $batchIds)->pluck('student_id')->map(fn ($v) => (int) $v)->all();
        foreach ($rows as $r) {
            if (!in_array((int) $r['student_id'], $sitting, true)) throw new BusinessException('student does not sit this subject', 'not_in_exam', 422);
        }
        $this->results->bulkSaveMarks($exam, $es->subject_id, $rows);
        return Result::where('exam_id', $exam->id)->where('subject_id', $es->subject_id)->whereIn('student_id', array_column($rows, 'student_id'))->get();
    }

    /** A student's numbers for one exam: per subject + total, percentage, pass, GPA (only with settings.use_gpa) */
    public function sheet(Exam $exam, Student $student, bool $useGpa): array
    {
        $religion = $student->religion;
        $enrollment = ($exam->academic_year_id ? $exam->enrollments()->where('student_id', $student->id)->first() : null) ?? Enrollment::where('student_id', $student->id)->where('program_id', $exam->program_id)
            ->when($exam->batchIds(), fn ($q, $ids) => $q->whereIn('batch_id', $ids))->orderByRaw("status = 'active' DESC")->latest('id')->first();
        $results = Result::where('exam_id', $exam->id)->where('student_id', $student->id)->get()->keyBy('subject_id');
        $rows = $this->subjectsOf($exam)
            ->filter(fn ($es) => !$es->subject?->is_optional || (int) $enrollment?->optional_subject_id === $es->subject_id || $results->has($es->subject_id))
            ->filter(fn ($es) => !$es->subject || $es->subject->forGroup($enrollment?->batch?->group_id ? (int) $enrollment->batch->group_id : null) || $results->has($es->subject_id))   // D296 GRP.3, D308
            ->filter(fn ($es) => !$es->subject || \App\Support\Religion::takes($es->subject->religion, $religion) || $results->has($es->subject_id))   // D314
            ->map(function ($es) use ($results) {
                $r = $results->get($es->subject_id);
                return ['subject_id' => $es->subject_id, 'subject' => $es->subject?->name, 'full_marks' => $es->full_marks, 'pass_marks' => $es->pass_marks,
                    'components' => $es->components, 'component_marks' => $r?->component_marks, 'marks_obtained' => $r?->marks_obtained,
                    'percentage' => $r?->percentage, 'grade' => $r?->grade, 'grade_label' => \App\Support\GradingScale::label($r?->grade), 'grade_point' => $r?->grade_point,
                    'is_absent' => (bool) $r?->is_absent, 'is_pass' => $r ? (bool) $r->is_pass : null, 'remarks' => $r?->teacher_remarks];
            })->values();
        $full = $rows->sum(fn ($r) => (float) $r['full_marks']);
        $got = $rows->sum(fn ($r) => (float) ($r['marks_obtained'] ?? 0));
        $complete = $rows->isNotEmpty() && $rows->every(fn ($r) => $r['is_pass'] !== null);
        $failed = $rows->contains(fn ($r) => $r['is_pass'] === false);        // one failed subject decides it even before the rest is entered
        return [
            'exam' => ['id' => $exam->id, 'name' => $exam->name, 'exam_type' => $exam->exam_type, 'academic_year' => (int) $exam->academic_year, 'status' => $exam->status],
            'student' => ['id' => $student->id, 'student_id' => $student->student_id, 'name' => $student->user?->name, 'name_alt' => \App\Support\AltName::of($student->user),
                'batch' => \App\Support\SectionName::short($enrollment?->batch, \App\Support\SectionName::sessionOf($enrollment)), 'program' => $exam->program?->name, 'roll_no' => $enrollment?->roll_no],
            'subjects' => $rows,
            'total' => ['full_marks' => round($full, 2), 'obtained' => round($got, 2), 'percentage' => $full > 0 ? round($got / $full * 100, 2) : null,
                'is_pass' => $failed ? false : ($complete ? true : null),
                'gpa' => $useGpa && ($complete || $failed) ? $this->results->gpa($results->toBase()->only($rows->pluck('subject_id')->all())->values()) : null],
            'use_gpa' => $useGpa,
        ];
    }

    /** D338 (5): marks saved as one number cannot be split into new parts - refused rather than counted as 0 */
    private function assertSplittable(Exam $exam, ExamSubject $es): void
    {
        $whole = Result::where('exam_id', $exam->id)->where('subject_id', $es->subject_id)->whereNull('component_marks')
            ->where('is_absent', false)->whereNotNull('marks_obtained')->exists();
        if ($whole) throw new BusinessException('marks were saved without parts', 'parts_after_marks', 422);
    }

    /** D338 (1): how many who sit a subject have a mark (or absent) saved, of how many */
    public function progressOf(Exam $exam, ExamSubject $es): array
    {
        $ids = $this->sittersQuery($exam, $es, null)
            ->when($es->subject?->religion, fn ($q, $rel) => $q->whereHas('student', fn ($s) => $s->where('religion', $rel)))
            ->pluck('student_id')->unique();
        $done = Result::where('exam_id', $exam->id)->where('subject_id', $es->subject_id)->whereIn('student_id', $ids)->count();
        return ['entered' => $done, 'total' => $ids->count()];
    }

    private function regrade(Exam $exam, ExamSubject $es): void
    {
        Result::where('exam_id', $exam->id)->where('subject_id', $es->subject_id)->get()->each(fn ($r) => $r->update(
            $this->results->score($es, $r->marks_obtained !== null ? (float) $r->marks_obtained : null, $r->component_marks, (bool) $r->is_absent)));
    }

    /**
     * docs/modules/coaching-private-batch.md "Merit List" + grading.md: every student who sits the exam (optionally one batch), total of
     * their marks and the percentage over the sum of the exam subjects' full marks; ranked by percentage, a tie shares the rank (1, 1, 3).
     * A student with no marks yet is listed last without a rank.
     */
    public function meritList(Exam $exam, ?int $batchId = null, ?int $groupId = null): array
    {
        // D296 GRP.4: a group subject counts only for that group, so the full marks are per group (the same for all without group subjects)
        $subjects = ExamSubject::where('exam_id', $exam->id)->with(['subject:id,group_id,religion', 'subject.groupLinks'])->get();
        // D314: a religion subject counts only for its religion (one of them per student), so the full marks follow the student's religion
        $fullFor = fn (?int $g, ?string $rel) => (float) $subjects->filter(fn ($es) => !$es->subject || ($es->subject->forGroup($g) && \App\Support\Religion::takes($es->subject->religion, $rel)))->sum('full_marks');   // D308
        $full = $fullFor($groupId, $subjects->first(fn ($es) => $es->subject?->religion)?->subject->religion);   // the header: one religion subject, as every student takes one
        $sitters = $exam->enrollments()->when($batchId, fn ($q) => $q->where('batch_id', $batchId))
            ->when($groupId, fn ($q) => $q->whereHas('batch', fn ($b) => $b->where('group_id', $groupId)))   // D296 GRP.4: every section of one group together
            ->with(['student:id,student_id,user_id,religion', 'student.user:id,name', 'batch:id,name,group_id', 'batch.group:id,name'])->get()->unique('student_id');
        $totals = Result::where('exam_id', $exam->id)->whereIn('student_id', $sitters->pluck('student_id'))
            ->selectRaw('student_id, SUM(COALESCE(marks_obtained, 0)) AS total, COUNT(*) AS n')->groupBy('student_id')->get()->keyBy('student_id');
        $rows = $sitters->map(function ($e) use ($totals, $fullFor) {
            $t = $totals->get($e->student_id);
            $full = $fullFor($e->batch?->group_id, $e->student?->religion);
            return ['student_id' => $e->student_id, 'code' => $e->student?->student_id, 'name' => $e->student?->user?->name, 'roll_no' => $e->roll_no,
                'batch' => \App\Support\SectionName::short($e->batch), 'group' => $e->batch?->group?->name, 'total' => $t ? round((float) $t->total, 2) : null,
                'percentage' => $t && $full > 0 ? round((float) $t->total / $full * 100, 2) : null, 'rank' => null];
        })->sortBy([fn ($a, $b) => ($b['percentage'] ?? -1) <=> ($a['percentage'] ?? -1), fn ($a, $b) => ((int) $a['roll_no']) <=> ((int) $b['roll_no'])])->values()->all();
        $rank = 0;
        foreach ($rows as $i => &$r) {
            if ($r['percentage'] === null) continue;
            if ($i === 0 || $r['percentage'] !== $rows[$i - 1]['percentage']) $rank = $i + 1;
            $r['rank'] = $rank;
        }
        unset($r);
        return ['full_marks' => round($full, 2), 'rows' => $rows];
    }

    private function assertOpen(Exam $exam): void
    {
        if ($exam->status === 'published') throw new BusinessException('exam is published', 'exam_published', 422);
    }
}
