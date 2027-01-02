<?php

namespace App\Services;

use App\Models\Student;
use Carbon\Carbon;

/**
 * D318 UPC.1: a student's younger siblings (stored in students.siblings.younger with a birth date and class) become
 *  - `upcoming`: admittable from age 4 for two years (age 4 and 5);
 *  - `class6`:   a class-6 admission reminder while studying in class 5 elsewhere, or aged 10 to 12.
 * An admitted sibling (admitted_student_id set) drops out. Tenant-scoped through the Student model; no SMS.
 */
class UpcomingSiblingService
{
    public function list(?Carbon $today = null): array
    {
        $today ??= Carbon::today();
        $out = [];
        Student::with('user:id,name')->whereNotNull('siblings')->orderBy('id')
            ->each(function (Student $s) use (&$out, $today) {
                foreach (array_values($s->siblings['younger'] ?? []) as $i => $sib) {
                    if (!empty($sib['admitted_student_id']) || empty($sib['name'])) continue;
                    $age = !empty($sib['dob']) ? Carbon::parse($sib['dob'])->diffInYears($today) : null;
                    $age = $age === null ? null : (int) floor($age);
                    $kind = self::isClassFive($sib['class'] ?? null) || ($age !== null && $age >= 10 && $age <= 12) ? 'class6'
                        : ($age !== null && $age >= 4 && $age <= 5 ? 'upcoming' : null);
                    if (!$kind) continue;
                    $out[] = ['kind' => $kind, 'elder_id' => $s->id, 'elder_student_id' => $s->student_id, 'elder_name' => $s->user?->name,
                        'index' => $i, 'name' => $sib['name'], 'dob' => $sib['dob'] ?? null, 'age' => $age,
                        'class' => $sib['class'] ?? null, 'institution' => $sib['institution'] ?? null,
                        // the admission form starts with the family's details, so the same guardian (phone) links the parent account
                        'prefill' => ['name' => $sib['name'], 'date_of_birth' => $sib['dob'] ?? null] + $s->only(['father_name', 'mother_name',
                            'guardian_phone', 'guardian_type', 'guardian_name', 'guardian_relation', 'present_address', 'permanent_address', 'religion', 'nationality'])];
                }
            });
        return $out;
    }

    public function markAdmitted(Student $elder, int $index, Student $admitted): void
    {
        $sib = $elder->siblings ?? [];
        if (!isset($sib['younger'][$index])) return;
        $sib['younger'][$index]['admitted_student_id'] = $admitted->id;
        $elder->forceFill(['siblings' => $sib])->save();
    }

    private static function isClassFive(?string $class): bool
    {
        if ($class === null) return false;
        $c = trim(strtr(mb_strtolower($class), ['৫' => '5']));
        return in_array($c, ['5', 'class 5', 'five', 'পঞ্চম', 'পঞ্চম শ্রেণি', 'পঞ্চম শ্রেণী', '৫ম', '5ম'], true);
    }
}
