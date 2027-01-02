<?php

namespace App\Services\Academic;

use App\Exceptions\BusinessException;
use App\Models\{AcademicYear, AuditLog, Batch, Program, YearStudent};
use App\Services\AcademicStructureService;
use Illuminate\Support\Facades\DB;

// D300 (6), D306 AY.4: sections of a class in a coming year are made only after its rolls are set; students are divided by
// roll serial ranges, odd / even roll, boys / girls, or moved by hand. Every teacher, staff and the principal may do it.
// Only year_students.batch_id changes; the enrollment takes the section at the year switch (AY.5).
class YearSectionService
{
    public function show(AcademicYear $year, int $programId, ?int $groupId): array
    {
        $program = Program::findOrFail($programId);
        $groupId = $program->has_groups ? $groupId : null;
        $places = $this->places($year, $programId, $groupId);
        $count = $places->whereNotNull('batch_id')->countBy('batch_id');
        return [
            'rolls_set' => $places->isNotEmpty() && $places->every(fn ($p) => $p->roll_no !== null),
            'students' => $places->count(),
            'unassigned' => $places->whereNull('batch_id')->count(),
            'sections' => $this->batches($year, $programId, $groupId)->map(fn (Batch $b) => ['id' => $b->id, 'name' => $b->name, 'students' => $count[$b->id] ?? 0])->values()->all(),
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
                    'name' => $name, 'academic_year_id' => $year->id]);
                AuditLog::record('year_section.created', $b);
            }
        });
        return $this->show($year, $programId, $groupId);
    }

    /** method serial: ranges [{batch_id, from, to}]; odd_even: odd_batch_id, even_batch_id; gender: male_batch_id, female_batch_id */
    public function divide(AcademicYear $year, int $programId, ?int $groupId, string $method, array $d): array
    {
        $program = Program::findOrFail($programId);
        $groupId = $program->has_groups ? $groupId : null;
        if ($program->has_groups && !$groupId) throw new BusinessException('group required', 'group_required', 422);
        $places = $this->places($year, $programId, $groupId);
        $this->assertRolls($places);
        $this->assertNotMoved($places);
        $own = $this->batches($year, $programId, $groupId)->keyBy('id');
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
        } else {
            [$boys, $girls] = [$pick($d['male_batch_id']), $pick($d['female_batch_id'])];
            foreach ($places as $p) {
                $g = $p->student?->gender;
                if ($g === 'male') $to[$p->id] = $boys; elseif ($g === 'female') $to[$p->id] = $girls;
            }
        }
        DB::transaction(function () use ($to, $places) {
            foreach ($to as $id => $b) YearStudent::whereKey($id)->update(['batch_id' => $b]);
            app(\App\Services\Notifications\Announcer::class)->yearSectionsChanged($places->whereIn('id', array_keys($to))->values());   // D365 PUSH.3
        });
        AuditLog::record('year_section.divided', $year);
        return $this->show($year, $programId, $groupId);
    }

    /** Custom: chosen students of the class move to one section of the same class (and group) and year */
    public function transfer(AcademicYear $year, array $studentIds, int $batchId): int
    {
        $batch = Batch::where('academic_year_id', $year->id)->findOrFail($batchId);
        $places = YearStudent::where('academic_year_id', $year->id)->whereIn('student_id', $studentIds)->where('status', '!=', 'cancelled')->get();
        $this->assertNotMoved($places);
        foreach ($places as $p) {
            if ($p->program_id !== $batch->program_id || ($batch->group_id && (int) $p->group_id !== (int) $batch->group_id)) {
                throw new BusinessException('section of another class', 'section_not_of_class', 422);
            }
            if ($p->roll_no === null) throw new BusinessException('rolls not set', 'roll_not_set', 422);
        }
        YearStudent::whereIn('id', $places->pluck('id'))->update(['batch_id' => $batch->id]);
        AuditLog::record('year_section.transferred', $batch);
        app(\App\Services\Notifications\Announcer::class)->yearSectionsChanged($places);   // D365 PUSH.3
        return $places->count();
    }

    private function places(AcademicYear $year, int $programId, ?int $groupId)
    {
        return YearStudent::where('academic_year_id', $year->id)->where('program_id', $programId)->where('status', '!=', 'cancelled')
            ->when($groupId, fn ($q) => $q->where('group_id', $groupId))->with('student:id,gender')->orderBy('roll_no')->orderBy('id')->get();
    }

    private function batches(AcademicYear $year, int $programId, ?int $groupId)
    {
        return Batch::where('academic_year_id', $year->id)->where('program_id', $programId)->where('whole_class', false)   // D399
            ->when($groupId, fn ($q) => $q->where('group_id', $groupId))->orderBy('name')->orderBy('id')->get();
    }

    /** D399 YR.1: who is in the new year already is not divided here (this would change only the place, not the enrollment); YR.2 opens it */
    private function assertNotMoved($places): void
    {
        if ($places->contains(fn ($p) => $p->status === 'active')) throw new BusinessException('the year has started for them', 'year_places_moved', 422);
    }

    private function assertRolls($places): void
    {
        if ($places->isEmpty() || $places->contains(fn ($p) => $p->roll_no === null)) throw new BusinessException('rolls not set', 'roll_not_set', 422);
    }
}
