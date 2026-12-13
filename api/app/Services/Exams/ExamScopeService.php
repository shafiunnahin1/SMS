<?php

namespace App\Services\Exams;

use App\Exceptions\BusinessException;
use App\Models\{Batch, BatchTeacher, Exam, Subject, Teacher, User};

// D297 (4) EXG.2: who may build which exams. Admin and institution staff (their department permission, checked by the route
// resolver): every class. A teacher: only the classes and subjects they teach - a subject they are the teacher of, or a
// section they are assigned to (a subject of it, or subject 0 = every subject of that section's class).
class ExamScopeService
{
    /** null = no limit; else ['programs' => int[], 'subjects' => int[]] */
    public function of(User $user): ?array
    {
        if ($user->role !== 'teacher') return null;
        $teacher = Teacher::where('user_id', $user->id)->first();
        if (!$teacher) return ['programs' => [], 'subjects' => []];
        $subjects = Subject::where('teacher_id', $teacher->id)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $rows = BatchTeacher::where('teacher_id', $teacher->id)->get(['batch_id', 'subject_id']);
        $subjects = array_merge($subjects, $rows->where('subject_id', '>', 0)->pluck('subject_id')->map(fn ($v) => (int) $v)->all());
        $wholeBatches = $rows->where('subject_id', 0)->pluck('batch_id')->all();
        if ($wholeBatches) {
            $programs = Batch::whereIn('id', $wholeBatches)->pluck('program_id')->all();
            $subjects = array_merge($subjects, Subject::whereIn('program_id', $programs)->pluck('id')->map(fn ($v) => (int) $v)->all());
        }
        $subjects = array_values(array_unique($subjects));
        $programs = Subject::whereIn('id', $subjects)->pluck('program_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
        return ['programs' => $programs, 'subjects' => $subjects];
    }

    public function assertProgram(?array $scope, int $programId): void
    {
        if ($scope !== null && !in_array($programId, $scope['programs'], true)) throw new BusinessException('not your class', 'forbidden', 403);
    }

    public function assertExam(?array $scope, Exam $exam): void
    {
        $this->assertProgram($scope, (int) $exam->program_id);
    }

    /** @param int[] $subjectIds */
    public function assertSubjects(?array $scope, array $subjectIds): void
    {
        if ($scope !== null && array_diff(array_map('intval', $subjectIds), $scope['subjects'])) throw new BusinessException('not your subject', 'forbidden', 403);
    }
}
