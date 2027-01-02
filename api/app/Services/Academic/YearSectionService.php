<?php

namespace App\Services\Academic;

use App\Exceptions\BusinessException;
use App\Models\{AcademicYear, AuditLog, Batch, Enrollment, Institution, Program, Student, YearStudent};
use App\Services\{AcademicStructureService, EnrollmentService};
use App\Support\Tenancy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// D300 (6), D306 AY.4: sections of a class in a coming year are made only after its rolls are set; students are divided by
// roll serial ranges, odd / even roll, boys / girls, or moved by hand. Every teacher, staff and the principal may do it.
// Before the year starts only year_students.batch_id changes; afterwards the same enrollment goes with it (D399 YR.2: one page shows the
// whole class by main roll, and its sections are made from there at any time).
class YearSectionService
{
    /**
     * The class (and group) of a year: its sections, and every student of every section (D399 YR.2) - main roll, section, section roll,
     * boy or girl, and last year's result, by which `merit` and `balanced` divide.
     */
    public function show(AcademicYear $year, int $programId, ?int $groupId): array
    {
        $program = Program::findOrFail($programId);
        $groupId = $program->has_groups ? $groupId : null;
        $this->join($year, $program);
        $places = $this->places($year, $programId, $groupId);
        $count = $places->whereNotNull('batch_id')->countBy('batch_id');
        $rolls = Enrollment::whereIn('id', $places->pluck('enrollment_id')->filter())->pluck('roll_no', 'id');
        $score = $this->scores($year, $programId, $groupId);
        return [
            'rolls_set' => $places->isNotEmpty() && $places->every(fn ($p) => $p->roll_no !== null),
            'students' => $places->count(),
            'unassigned' => $places->whereNull('batch_id')->count(),
            'group_rolls' => app(\App\Services\InstitutionSettings::class)->rollScope(Tenancy::current()) === 'group' && $groupId !== null,
            'sections' => $this->batches($year, $programId, $groupId)->load('teacher.user:id,name')->reject(fn (Batch $b) => $b->status === 'archived' && !isset($count[$b->id]))->map(fn (Batch $b) => ['id' => $b->id, 'name' => $b->name, 'short' => \App\Support\SectionName::short($b), 'students' => $count[$b->id] ?? 0,
                'own_rolls' => $b->own_rolls, 'teacher' => $b->teacher?->user?->name, 'max_capacity' => $b->max_capacity])->values()->all(),
            'members' => $places->map(fn ($p) => ['student_id' => $p->student_id, 'roll_no' => $p->roll_no, 'batch_id' => $p->batch_id,
                'section_roll' => $p->status === 'active' ? $rolls[$p->enrollment_id] ?? null : null, 'gender' => $p->student?->gender ?: null, 'score' => $score[$p->student_id] ?? null])->values()->all(),
        ];
    }

    /** New sections (names) of the class in that year; the class's rolls must be set first */
    public function create(AcademicYear $year, int $programId, ?int $groupId, array $names): array
    {
        $program = Program::findOrFail($programId);
        if ($program->has_groups && !$groupId) throw new BusinessException('group required', 'group_required', 422);
        $this->assertRolls($this->places($year, $programId, $program->has_groups ? $groupId : null));
        DB::transaction(function () use ($year, $program, $groupId, $names) {
            foreach (array_unique(array_map('trim', $names)) as $name) {
                $b = app(AcademicStructureService::class)->saveBatch(['program_id' => $program->id, 'group_id' => $program->has_groups ? $groupId : null,
                    'name' => $name, 'academic_year_id' => $year->id, 'max_capacity' => null]);   // D399 YR.2: no limit until the school sets one
                AuditLog::record('year_section.created', $b);
            }
        });
        return $this->show($year, $programId, $groupId);
    }

    /** method merit: parts [{batch_id, count}]; balanced: batch_ids; serial: ranges [{batch_id, from, to}]; odd_even: odd_batch_id, even_batch_id; gender: male_batch_id, female_batch_id */
    public function divide(AcademicYear $year, int $programId, ?int $groupId, string $method, array $d): array
    {
        $program = Program::findOrFail($programId);
        $groupId = $program->has_groups ? $groupId : null;
        if ($program->has_groups && !$groupId) throw new BusinessException('group required', 'group_required', 422);
        $places = $this->places($year, $programId, $groupId);
        $this->assertRolls($places);
        $own = $this->batches($year, $programId, $groupId)->where('status', '!=', 'archived')->keyBy('id');
        $pick = function ($id) use ($own) {
            if (!$own->has((int) $id)) throw new BusinessException('section of another class or year', 'section_not_of_class', 422);
            return (int) $id;
        };
        $to = [];   // year_student id => batch id
        if ($method === 'serial') {
            foreach ($d['ranges'] as $r) {
                $b = $pick($r['batch_id']);
                foreach ($places as $p) if ($p->roll_no >= (int) $r['from'] && $p->roll_no <= (int) $r['to']) $to[$p->id] = $b;
            }
        } elseif ($method === 'odd_even') {
            [$odd, $even] = [$pick($d['odd_batch_id']), $pick($d['even_batch_id'])];
            foreach ($places as $p) $to[$p->id] = $p->roll_no % 2 ? $odd : $even;
        } elseif ($method === 'merit') {   // D399 YR.2: the best of last year's results first, so many to each section in turn
            $left = $this->byMerit($year, $programId, $groupId, $places);
            foreach ($d['parts'] as $part) {
                $b = $pick($part['batch_id']);
                foreach ($left->splice(0, (int) $part['count']) as $p) $to[$p->id] = $b;
            }
        } elseif ($method === 'balanced') {   // 1 2 3 3 2 1: every section gets its share of each level
            $ids = array_map($pick, $d['batch_ids']);
            $n = count($ids);
            foreach ($this->byMerit($year, $programId, $groupId, $places)->values() as $i => $p) $to[$p->id] = $ids[intdiv($i, $n) % 2 ? $n - 1 - $i % $n : $i % $n];
        } else {
            [$boys, $girls] = [$pick($d['male_batch_id']), $pick($d['female_batch_id'])];
            foreach ($places as $p) {
                $g = $p->student?->gender;
                if ($g === 'male') $to[$p->id] = $boys; elseif ($g === 'female') $to[$p->id] = $girls;
            }
        }
        $this->assign($year, $places, $to);
        AuditLog::record('year_section.divided', $year, ['method' => $method, 'program_id' => $programId]);
        return $this->show($year, $programId, $groupId);
    }

    /** Custom: chosen students of the class move to one section of the same class (and group) and year; null = out of their section, back to the whole class */
    public function transfer(AcademicYear $year, array $studentIds, ?int $batchId): int
    {
        $batch = $batchId ? Batch::where('academic_year_id', $year->id)->where('whole_class', false)->where('status', '!=', 'archived')->findOrFail($batchId) : null;
        $places = YearStudent::where('academic_year_id', $year->id)->whereIn('student_id', $studentIds)->where('status', '!=', 'cancelled')->orderBy('roll_no')->orderBy('id')->get();
        foreach ($places as $p) {
            if ($batch && ($p->program_id !== $batch->program_id || ($batch->group_id && (int) $p->group_id !== (int) $batch->group_id))) {
                throw new BusinessException('section of another class', 'section_not_of_class', 422);
            }
            if ($p->roll_no === null) throw new BusinessException('rolls not set', 'roll_not_set', 422);
        }
        $this->assign($year, $places, $places->mapWithKeys(fn ($p) => [$p->id => $batchId])->all());
        AuditLog::record('year_section.transferred', $batch ?? $year);
        return $places->count();
    }

    /**
     * D399 YR.2: $to = place id => section (null = none). Before the year starts only the place changes; afterwards the same enrollment goes
     * with it, with the main roll (or, in a section that numbers its own, the next one). The main roll never changes here.
     */
    private function assign(AcademicYear $year, Collection $places, array $to): void
    {
        $told = DB::transaction(function () use ($year, $places, $to) {
            Institution::whereKey(Tenancy::current()->id)->lockForUpdate()->value('id');   // one at a time with the year's own move (YearSwitchService)
            $now = YearStudent::whereIn('id', array_keys($to))->lockForUpdate()->get()->keyBy('id');
            $enrolled = Enrollment::whereIn('id', $now->pluck('enrollment_id')->filter())->whereIn('status', ['active', 'pending'])->lockForUpdate()->get()->keyBy('id');
            $sections = Batch::whereIn('id', array_filter(array_unique($to)))->get()->keyBy('id');
            $next = []; $moves = []; $told = []; $classes = [];
            foreach ($places->whereIn('id', array_keys($to))->sortBy([['roll_no', 'asc'], ['id', 'asc']]) as $was) {
                $p = $now[$was->id];
                $batchId = $to[$p->id];
                $e = $p->status === 'active' ? $enrolled[$p->enrollment_id] ?? null : null;
                if ($e) {
                    $batch = $batchId ? $sections[$batchId] : YearSwitchService::whole($year, $p->program_id, $p->group_id);
                    if ((int) $e->batch_id !== (int) $batch->id) {
                        if ($batch->own_rolls) $next[$batch->id] ??= (int) Enrollment::where('batch_id', $batch->id)->whereIn('status', ['active', 'pending'])->max('roll_no');
                        $moves[] = ['enrollment' => $e, 'batch' => $batch, 'roll' => $batch->own_rolls ? ++$next[$batch->id] : (int) $p->roll_no];
                        if ($p->batch_id && $batchId) $told[] = [$e->student_id, $batch];
                    }
                }
                $classes[$p->program_id . ':' . $p->group_id] = [$p->program_id, $p->group_id];
                if ((int) $p->batch_id !== (int) $batchId) $p->update(['batch_id' => $batchId]);
            }
            app(EnrollmentService::class)->moveSections($moves);
            // the whole-class list is put away while nobody is in it (its marked days stay) and opens again with the first student
            foreach ($classes as [$program, $group]) {
                $whole = Batch::where('academic_year_id', $year->id)->where('program_id', $program)->where('group_id', $group)->where('whole_class', true)->first();
                if ($whole && $whole->status !== 'archived' && !YearSwitchService::seated($whole)) $whole->update(['status' => 'archived']);
            }
            return $told;
        });
        $announcer = app(\App\Services\Notifications\Announcer::class);
        $announcer->yearSectionsChanged($places->whereIn('id', array_keys($to))->where('status', '!=', 'active')->values());   // D365 PUSH.3
        $students = Student::with(['user:id,name', 'parents:id'])->whereIn('id', array_column($told, 0))->get()->keyBy('id');
        foreach ($told as [$id, $batch]) if ($students->has($id)) $announcer->sectionChanged($students[$id], $batch);
    }

    /** D399 YR.2: the section's rolls run from 1 in the order of the main roll ($own), or are the main rolls again */
    public function rolls(AcademicYear $year, int $batchId, bool $own): void
    {
        $batch = Batch::where('academic_year_id', $year->id)->where('whole_class', false)->findOrFail($batchId);
        if ($own && $batch->group_id && app(\App\Services\InstitutionSettings::class)->rollScope(Tenancy::current()) === 'group') {
            throw new BusinessException('one roll sequence across the group', 'section_rolls_one_sequence', 422);
        }
        DB::transaction(function () use ($batch, $own, $year) {
            Institution::whereKey(Tenancy::current()->id)->lockForUpdate()->value('id');
            $batch->update(['own_rolls' => $own]);
            $main = YearStudent::where('academic_year_id', $year->id)->where('batch_id', $batch->id)->where('status', 'active')->whereNotNull('roll_no')->pluck('roll_no', 'enrollment_id');
            $in = Enrollment::where('batch_id', $batch->id)->whereIn('status', ['active', 'pending'])->whereIn('id', $main->keys())->pluck('id')->sortBy(fn ($id) => $main[$id])->values();
            app(EnrollmentService::class)->setRolls($in->mapWithKeys(fn ($id, $i) => [$id => $own ? $i + 1 : (int) $main[$id]])->all());
            AuditLog::record('year_section.rolls', $batch, ['own_rolls' => $own]);
        });
    }

    /** D399 YR.2: the main rolls were set again after the year started - a section roll that was the main roll stays it. $before = place id => earlier main roll */
    public function followMain(array $before): void
    {
        $places = YearStudent::whereIn('id', array_keys($before))->where('status', 'active')->whereNotNull('enrollment_id')->whereNotNull('roll_no')->get()->keyBy('enrollment_id');
        if ($places->isEmpty()) return;
        $rolls = Enrollment::whereIn('id', $places->keys())->whereIn('status', ['active', 'pending'])->whereIn('batch_id', Batch::where('own_rolls', false)->select('id'))->get()
            ->filter(fn ($e) => $e->roll_no === null || (int) $e->roll_no === (int) $before[$places[$e->id]->id])->mapWithKeys(fn ($e) => [$e->id => (int) $places[$e->id]->roll_no])->all();
        app(EnrollmentService::class)->setRolls($rolls);
    }

    /** D399 YR.2: boy or girl for many students of the class at once; only where it is missing (a set one is changed on the student's own form) */
    public function genders(AcademicYear $year, array $male, array $female): int
    {
        return DB::transaction(function () use ($year, $male, $female) {
            $n = 0;
            foreach (['male' => $male, 'female' => $female] as $gender => $ids) {
                $n += Student::whereIn('id', YearStudent::where('academic_year_id', $year->id)->where('status', '!=', 'cancelled')->whereIn('student_id', $ids)->select('student_id'))
                    ->where(fn ($q) => $q->whereNull('gender')->orWhere('gender', ''))->update(['gender' => $gender]);
            }
            if ($n) AuditLog::record('student.genders_filled', $year, ['students' => $n]);
            return $n;
        });
    }

    /**
     * D399 YR.2: every student of the class has a main roll. Whoever came into the running year another way (an ordinary admission, a move by
     * hand) gets a place with the roll held there, or the next free one; a place follows its student to another section or class.
     */
    private function join(AcademicYear $year, Program $program): void
    {
        if ($year->end_date->lt(today()) || !in_array(Tenancy::current()->institution_type, YearService::YEAR_TYPES, true)) return;
        $find = function () use ($year, $program) {
            $es = Enrollment::with('batch')->whereHas('student')->whereIn('status', ['active', 'pending'])->where('program_id', $program->id)->where(fn ($q) => YearSwitchService::ofYear($q, $year))
                ->orderBy('batch_id')->orderByRaw('roll_no IS NULL')->orderBy('roll_no')->orderBy('id')->get();
            $places = YearStudent::where('academic_year_id', $year->id)->whereIn('student_id', $es->pluck('student_id'))->get()->keyBy('student_id');
            return [$es->filter(function ($e) use ($places, $program) {
                $p = $places->get($e->student_id);
                if ($p && in_array($p->status, YearStudent::OPEN, true)) return false;   // the year's own move joins these
                return !$p || $p->status === 'cancelled' || (int) $p->enrollment_id !== (int) $e->id || (int) $p->program_id !== (int) $program->id
                    || (int) $p->batch_id !== ($e->batch->whole_class ? 0 : (int) $e->batch_id) || (int) $p->group_id !== ($program->has_groups ? (int) $e->batch->group_id : 0);
            }), $places];
        };
        if ($find()[0]->isEmpty()) return;
        DB::transaction(function () use ($find, $year, $program) {
            Institution::whereKey(Tenancy::current()->id)->lockForUpdate()->value('id');
            [$es, $places] = $find();
            $joined = 0; $clash = [];
            $had = YearStudent::where('academic_year_id', $year->id)->where('program_id', $program->id)->where('status', '!=', 'cancelled')->whereNotNull('batch_id')->distinct()->pluck('batch_id')->flip();
            $held = YearStudent::where('academic_year_id', $year->id)->where('program_id', $program->id)->where('status', '!=', 'cancelled')->whereNotNull('roll_no')->get(['group_id', 'roll_no'])
                ->map(fn ($p) => (int) $p->group_id . ':' . $p->roll_no)->flip();
            // whoever's own roll is free keeps it before the others take new ones
            foreach ($es->sortBy(fn ($e) => isset($held[($program->has_groups ? (int) $e->batch->group_id : 0) . ':' . $e->roll_no]) ? 1 : 0) as $e) {
                $p = $places->get($e->student_id);
                $group = $program->has_groups ? $e->batch->group_id : null;
                $data = ['program_id' => $program->id, 'group_id' => $group, 'batch_id' => $e->batch->whole_class ? null : $e->batch_id, 'enrollment_id' => $e->id, 'status' => 'active', 'move_error' => null];
                if (!$p || $p->status === 'cancelled' || (int) $p->program_id !== (int) $program->id || (int) $p->group_id !== (int) $group || $p->roll_no === null) {
                    $class = fn () => YearStudent::where('academic_year_id', $year->id)->where('program_id', $program->id)->where('group_id', $group)->where('status', '!=', 'cancelled')->where('student_id', '!=', $e->student_id);
                    $free = $e->roll_no && !$e->batch->own_rolls && !$class()->where('roll_no', $e->roll_no)->exists();
                    if (!$free && $e->roll_no) $clash[$e->batch_id] = true;
                    $data += ['roll_no' => $free ? (int) $e->roll_no : (int) $class()->max('roll_no') + 1, 'roll_manual' => false];
                    $joined++;
                }
                if ($p) $p->update($data + ($p->status === 'cancelled' ? ['source' => 'admission', 'admitted_at' => $e->enrolled_at->toDateString()] : []));
                else YearStudent::create($data + ['academic_year_id' => $year->id, 'student_id' => $e->student_id, 'source' => 'admission', 'admitted_at' => $e->enrolled_at->toDateString()]);
            }
            // a section that numbered itself before its class had main rolls goes on doing so
            Batch::whereIn('id', array_keys(array_diff_key($clash, $had->all())))->where('whole_class', false)->update(['own_rolls' => true]);
            if ($joined) AuditLog::record('year_student.joined', $year, ['students' => $joined, 'program_id' => $program->id]);
        });
    }

    /** last year's result (percentage) of each student: the class's roll setup, else the newest published result sheets of that year */
    private function scores(AcademicYear $year, int $programId, ?int $groupId): array
    {
        $rolls = app(RollSetupService::class);
        $setup = \App\Models\RollSetup::where('academic_year_id', $year->id)->where('program_id', $programId)->where('academic_group_id', $groupId)->first();
        if ($setup && ($setup->weights || $setup->result_sheet_id)) {
            $out = collect($rolls->rank($year, $programId, $setup->weights ?? [], $setup->absent_rule ?? 'zero', $setup->tie_rule ?? 'old_roll', $setup->result_sheet_id, $groupId))
                ->whereNotNull('score')->mapWithKeys(fn ($r) => [$r['student']['id'] => (float) $r['score']])->all();
            if ($out) return $out;
        }
        $out = [];
        foreach ($rolls->sheets($year) as $sheet) foreach ($sheet['results'] as $r) if ($r['total_percentage'] !== null) $out[$r['student_id']] ??= round((float) $r['total_percentage'], 2);
        return $out;
    }

    /** the best result first; whoever has none follows by the main roll */
    private function byMerit(AcademicYear $year, int $programId, ?int $groupId, Collection $places): Collection
    {
        $score = $this->scores($year, $programId, $groupId);
        return $places->sortBy([fn ($a, $b) => ($score[$b->student_id] ?? -1) <=> ($score[$a->student_id] ?? -1), fn ($a, $b) => $a->roll_no <=> $b->roll_no, fn ($a, $b) => $a->id <=> $b->id])->values();
    }

    /** the class's students by main roll; who has left the school or the class since the year started is not among them */
    private function places(AcademicYear $year, int $programId, ?int $groupId): Collection
    {
        $all = YearStudent::where('academic_year_id', $year->id)->where('program_id', $programId)->where('status', '!=', 'cancelled')
            ->whereHas('student')   // a deleted student is not in the class
            ->when($groupId, fn ($q) => $q->where('group_id', $groupId))->with('student:id,gender')->orderByRaw('roll_no IS NULL')->orderBy('roll_no')->orderBy('id')->get();
        $here = Enrollment::whereIn('id', $all->where('status', 'active')->pluck('enrollment_id')->filter())->whereIn('status', ['active', 'pending'])->pluck('id')->flip();
        return $all->filter(fn ($p) => $p->status !== 'active' || isset($here[$p->enrollment_id]))->values();
    }

    private function batches(AcademicYear $year, int $programId, ?int $groupId)
    {
        return Batch::where('academic_year_id', $year->id)->where('program_id', $programId)->where('whole_class', false)   // D399
            ->when($groupId, fn ($q) => $q->where('group_id', $groupId))->orderBy('name')->orderBy('id')->get();
    }

    private function assertRolls($places): void
    {
        if ($places->isEmpty() || $places->contains(fn ($p) => $p->roll_no === null)) throw new BusinessException('rolls not set', 'roll_not_set', 422);
    }
}
