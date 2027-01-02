<?php

namespace App\Services\Academic;

use App\Exceptions\BusinessException;
use App\Models\{AcademicYear, AuditLog, Program, Student, YearStudent};
use App\Notifications\GeneralNotification;
use App\Services\Push\Push;
use App\Services\Sms\SmsEventPolicy;
use Illuminate\Support\Str;

// D307 AY.6: the new roll list of a class in a coming year - seen / printed by staff and teachers; publishing tells each student
// and guardian in the app and sends one SMS per guardian phone (event roll_published).
class RollListService
{
    public function rows(AcademicYear $year, int $programId, ?int $groupId = null): array
    {
        Program::findOrFail($programId);
        $rows = app(YearStudentService::class)->list($year, $programId);
        return $groupId ? array_values(array_filter($rows, fn ($r) => (int) ($r['group']['id'] ?? 0) === $groupId)) : $rows;   // D351 RPG.1: one group's list
    }

    /** Returns [students, notified users, sms] */
    public function publish(AcademicYear $year, int $programId, ?int $actorId, ?int $groupId = null): array
    {
        $program = Program::findOrFail($programId);
        $places = YearStudent::where('academic_year_id', $year->id)->where('program_id', $programId)->where('status', '!=', 'cancelled')
            ->when($groupId, fn ($q) => $q->where('group_id', $groupId))   // D351 RPG.1: publish one group
            ->with(['student.user', 'student.parents', 'batch:id,name'])->orderBy('roll_no')->get();
        if ($places->isEmpty() || $places->contains(fn ($p) => $p->roll_no === null)) throw new BusinessException('rolls not set', 'roll_not_set', 422);
        $policy = app(SmsEventPolicy::class);
        $smsOn = $policy->mode('roll_published') !== 'off';
        $users = 0; $sms = 0;
        $push = app(Push::class);
        $phones = $push->reachable($places->flatMap(fn ($p) => [$p->student?->user_id, ...($p->student?->parents?->modelKeys() ?? [])])->filter()->unique()->all(), 'roll_published');   // D365 PUSH.1
        foreach ($places as $p) {
            $s = $p->student;
            $vars = ['name' => $s?->user?->name ?? $s?->student_id, 'year' => $year->name, 'class' => $program->name, 'roll' => $p->roll_no,
                'section' => ($own = \App\Support\SectionName::own($p->batch)) ? __('years.section', ['name' => $own]) : ''];
            $body = __('years.roll_body', $vars);
            foreach (array_filter([$s?->user, ...($s?->parents ?? [])]) as $u) {
                if (!$u->is_active) continue;   // D365 BELL.1
                $row = (new GeneralNotification(__('years.roll_title'), $body, 'roll_published', ['academic_year_id' => $year->id]))->pushedBySender();
                $row->id = (string) Str::uuid();
                $u->notify($row);
                if (isset($phones[$u->id])) $push->tell($u, 'roll_published', $row->id);
                $users++;
            }
            if ($smsOn && $s?->guardian_phone && $policy->dispatch('roll_published', $s->guardian_phone, app(\App\Services\Sms\SmsTemplates::class)->text('roll_published', ['name' => Str::limit((string) $vars['name'], 40)] + $vars), $actorId) !== 'off') $sms++;
        }
        AuditLog::record('roll_list.published', $program);
        return ['students' => $places->count(), 'notified' => $users, 'sms' => $sms];
    }
}
