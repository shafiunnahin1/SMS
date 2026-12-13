<?php

namespace App\Services\Academic;

use App\Exceptions\BusinessException;
use App\Models\{AcademicYear, AuditLog, Program, Student, YearStudent};
use App\Notifications\GeneralNotification;
use App\Services\Sms\SmsEventPolicy;
use Illuminate\Support\Str;

// D307 AY.6: the new roll list of a class in a coming year - seen / printed by staff and teachers; publishing tells each student
// and guardian in the app and sends one SMS per guardian phone (event roll_published).
class RollListService
{
    public function rows(AcademicYear $year, int $programId): array
    {
        Program::findOrFail($programId);
        return app(YearStudentService::class)->list($year, $programId);
    }

    /** Returns [students, notified users, sms] */
    public function publish(AcademicYear $year, int $programId, ?int $actorId): array
    {
        $program = Program::findOrFail($programId);
        $places = YearStudent::where('academic_year_id', $year->id)->where('program_id', $programId)->where('status', '!=', 'cancelled')
            ->with(['student.user', 'student.parents', 'batch:id,name'])->orderBy('roll_no')->get();
        if ($places->isEmpty() || $places->contains(fn ($p) => $p->roll_no === null)) throw new BusinessException('rolls not set', 'roll_not_set', 422);
        $policy = app(SmsEventPolicy::class);
        $smsOn = $policy->mode('roll_published') !== 'off';
        $users = 0; $sms = 0;
        foreach ($places as $p) {
            $s = $p->student;
            $vars = ['name' => $s?->user?->name ?? $s?->student_id, 'year' => $year->name, 'class' => $program->name, 'roll' => $p->roll_no,
                'section' => $p->batch ? __('years.section', ['name' => $p->batch->name]) : ''];
            $body = __('years.roll_body', $vars);
            foreach (array_filter([$s?->user, ...($s?->parents ?? [])]) as $u) {
                $u->notify(new GeneralNotification(__('years.roll_title'), $body, 'roll_published', ['academic_year_id' => $year->id]));
                $users++;
            }
            if ($smsOn && $s?->guardian_phone && $policy->dispatch('roll_published', $s->guardian_phone, __('years.roll_sms', ['name' => Str::limit((string) $vars['name'], 40)] + $vars), $actorId) !== 'off') $sms++;
        }
        AuditLog::record('roll_list.published', $program);
        return ['students' => $places->count(), 'notified' => $users, 'sms' => $sms];
    }
}
