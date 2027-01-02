<?php

namespace App\Services\Exams;

use App\Exceptions\BusinessException;
use App\Models\{Exam, ExamGroup, ExamGroupProgram};
use Illuminate\Support\Facades\DB;

// D297 (1)(2) EXG.1: an exam group and its classes; a class with exams in the group stays; a group with exams is not deleted
class ExamGroupService
{
    public function save(?ExamGroup $group, array $data): ExamGroup
    {
        return DB::transaction(function () use ($group, $data) {
            $fields = array_intersect_key($data, array_flip(['name', 'academic_year', 'kind', 'note']));
            $group ? $group->update($fields) : $group = ExamGroup::create($fields);
            if (array_key_exists('program_ids', $data)) $this->syncPrograms($group, array_map('intval', $data['program_ids'] ?? []));
            return $group->fresh();
        });
    }

    public function delete(ExamGroup $group): void
    {
        if (Exam::where('exam_group_id', $group->id)->exists()) throw new BusinessException('exam group has exams', 'exam_group_in_use', 422);
        DB::transaction(function () use ($group) {
            ExamGroupProgram::where('exam_group_id', $group->id)->delete();
            $group->delete();
        });
    }

    /** D297 (2): an exam inside a group belongs to one of the group's classes */
    public function assertProgram(int $groupId, int $programId): void
    {
        if (!ExamGroupProgram::where('exam_group_id', $groupId)->where('program_id', $programId)->exists()) {
            throw new BusinessException('class not in the exam group', 'not_in_exam_group', 422);
        }
    }

    private function syncPrograms(ExamGroup $group, array $ids): void
    {
        $have = ExamGroupProgram::where('exam_group_id', $group->id)->pluck('program_id')->map(fn ($v) => (int) $v)->all();
        $gone = array_diff($have, $ids);
        if ($gone && Exam::where('exam_group_id', $group->id)->whereIn('program_id', $gone)->exists()) {
            throw new BusinessException('class has exams in the group', 'exam_class_in_use', 422);
        }
        ExamGroupProgram::where('exam_group_id', $group->id)->whereIn('program_id', $gone)->delete();
        foreach (array_diff(array_unique($ids), $have) as $pid) ExamGroupProgram::create(['exam_group_id' => $group->id, 'program_id' => $pid]);
    }
}
