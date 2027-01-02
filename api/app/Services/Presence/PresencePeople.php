<?php

namespace App\Services\Presence;

use App\Models\{LeaveApplication, StaffMember, Teacher, User};
use App\Services\Hr\{HrCalendar, LeaveService};
use Carbon\CarbonImmutable;

// D383 (10): who gives attendance by the router - a user with an active teacher or staff member record, never a student or guardian
class PresencePeople
{
    public const ZONE = 'Asia/Dhaka';

    public function __construct(private HrCalendar $calendar, private LeaveService $leaves) {}

    /** @return array{0:string,1:Teacher|StaffMember}|null */
    public function of(User $u): ?array
    {
        if (!$u->is_active || in_array($u->role, ['student', 'parent'], true)) return null;
        if ($t = Teacher::where('user_id', $u->id)->where('status', '!=', 'inactive')->first()) return ['teacher', $t];
        $s = StaffMember::where('user_id', $u->id)->where('status', '!=', 'inactive')->first();
        return $s ? ['staff', $s] : null;
    }

    /** everyone with a login @return array<int, array{0:string,1:Teacher|StaffMember}> by user id */
    public function all(): array
    {
        $out = [];
        $live = fn ($q) => $q->where('is_active', true)->whereNotIn('role', ['student', 'parent']);
        foreach (StaffMember::where('status', '!=', 'inactive')->whereHas('user', $live)->with('user:id,name,institution_id,notification_preferences')->get() as $s) $out[(int) $s->user_id] = ['staff', $s];
        foreach (Teacher::where('status', '!=', 'inactive')->whereHas('user', $live)->with('user:id,name,institution_id,notification_preferences')->get() as $t) $out[(int) $t->user_id] = ['teacher', $t];
        return $out;
    }

    /** D383 (4) WIFI.2: "I give attendance by hand" - this person is not reminded about the phone */
    public static function byHand(User $u): bool { return (bool) (($u->notification_preferences ?? [])['presence_by_hand'] ?? false); }

    public function workingDay(string $date): bool { return $this->calendar->dates($date, $date) !== []; }

    public function onLeave(string $type, Teacher|StaffMember $payee, string $date): bool
    {
        foreach (LeaveApplication::where('status', 'approved')->where($type === 'teacher' ? 'user_id' : 'staff_id', $type === 'teacher' ? $payee->user_id : $payee->id)
            ->where('from_date', '<=', $date)->where('to_date', '>=', $date)->get() as $leave) {
            if (in_array($date, $this->leaves->snapshot($leave)['dates'], true)) return true;
        }
        return false;
    }

    public function employed(Teacher|StaffMember $payee, string $date): bool
    {
        return !($payee->joining_date && $date < $payee->joining_date->toDateString()) && !($payee->leaving_date && $date > $payee->leaving_date->toDateString());
    }

    public static function dateOf(\DateTimeInterface $at): string { return CarbonImmutable::instance($at)->setTimezone(self::ZONE)->toDateString(); }

    /** @return array{0:CarbonImmutable,1:CarbonImmutable} the first moment of the Dhaka day and of the next one, in the app's zone */
    public static function bounds(string $date): array
    {
        $from = CarbonImmutable::parse($date, self::ZONE)->startOfDay();
        return [$from->setTimezone(config('app.timezone')), $from->addDay()->setTimezone(config('app.timezone'))];
    }
}
