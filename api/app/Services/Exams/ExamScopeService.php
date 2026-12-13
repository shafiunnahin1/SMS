<?php

namespace App\Services\Exams;

use App\Exceptions\BusinessException;
use App\Models\{Exam, User};

// D297 (4) EXG.2 / D298 EXG.4: who may build which exams. Admin, institution staff (department permission, checked by the
// route resolver) and teachers: every class (D298 lifted D297's own-class limit for teachers).
class ExamScopeService
{
    /** null = no limit. D298 (owner, 2026-12-13): a teacher builds exams in every class, like admin and staff - so no limit for
     *  anyone; the assert* helpers stay so a future limit has one place to live. */
    public function of(User $user): ?array
    {
        return null;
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
