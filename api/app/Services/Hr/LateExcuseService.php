<?php

namespace App\Services\Hr;

use App\Exceptions\BusinessException;
use App\Models\{AuditLog, StaffAttendance, StaffMember, Teacher, TeacherAttendance, User};
use App\Services\ModuleGate;
use App\Services\Notifications\PresenceAnnouncer;
use App\Services\Presence\PresenceDay;
use App\Support\{PayeeNames, Tenancy};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// D400 (4) PRL.4: the late days of a month, excusing one with a reason and taking that back; and the working days nobody entered. No salary here.
class LateExcuseService
{
    public function __construct(private PayrollFreeze $freeze, private PresenceAnnouncer $news, private AttendanceSummary $summary) {}

    public function late(User $by, string $month): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $month);
        $rows = collect();
        foreach (['teacher', 'staff'] as $type) foreach (PresenceDay::model($type)::where('status', 'late')->whereBetween('date', [$start->toDateString(), $start->endOfMonth()->toDateString()])->get() as $r)
            $rows->push((object) ['payee_type' => $type, 'payee_id' => $r->{$type . '_id'}, 'row' => $r]);
        $names = PayeeNames::of($rows);
        $users = User::inTenant()->whereIn('id', $rows->pluck('row.late_excused_by')->filter()->unique())->pluck('name', 'id');
        $own = $this->ownIds($by);
        $closed = [];
        return $rows->sortBy([fn ($a, $b) => $b->row->date <=> $a->row->date, fn ($a, $b) => [$a->payee_type, $a->payee_id] <=> [$b->payee_type, $b->payee_id]])->map(function ($x) use ($names, $users, $own, &$closed, $month) {
            $key = "{$x->payee_type}:{$x->payee_id}";
            $closed[$key] ??= $this->freeze->holds($x->payee_type, $x->payee_id, $month . '-01');
            return ['id' => $x->row->id, 'type' => $x->payee_type, 'name' => $names[$key] ?? '', 'date' => $x->row->date->toDateString(), 'check_in' => $x->row->check_in ? substr($x->row->check_in, 0, 5) : null,
                'excused' => $x->row->lateExcused(), 'reason' => $x->row->late_excuse_reason, 'excused_by' => $users[$x->row->late_excused_by] ?? null, 'own' => in_array($key, $own, true), 'closed' => $closed[$key]];
        })->values()->all();
    }

    public function excuse(User $by, string $type, int $id, ?string $reason): void
    {
        DB::transaction(function () use ($by, $type, $id, $reason) {
            Tenancy::current()->newQuery()->whereKey(Tenancy::current()->id)->lockForUpdate()->firstOrFail();   // the approval of a pay takes the same lock
            /** @var TeacherAttendance|StaffAttendance $row */
            $row = PresenceDay::model($type)::whereKey($id)->lockForUpdate()->firstOrFail();
            $payee = $type === 'teacher' ? Teacher::withTrashed()->findOrFail($row->teacher_id) : StaffMember::withTrashed()->findOrFail($row->staff_id);
            if (AttendanceRequestService::own($by, $payee->user_id)) throw new BusinessException('own matter', 'own_matter', 403);
            if ($row->status !== 'late') throw ValidationException::withMessages(['date' => __('errors.late_excuse_not_late')]);
            if ($this->freeze->holds($type, $payee->id, $row->date->toDateString())) throw ValidationException::withMessages(['date' => __('errors.presence_payroll_closed')]);
            if ($row->lateExcused() === ($reason !== null)) return;   // pressed twice: the first one holds
            $old = $row->only($row::EXCUSE);
            $row->forceFill(['late_excused_by' => $reason === null ? null : $by->id, 'late_excused_at' => $reason === null ? null : now(), 'late_excuse_reason' => $reason])->save();
            AuditLog::record($reason === null ? 'attendance.late_excuse_taken_back' : 'attendance.late_excused', $row, ['old' => $old, 'new' => $row->only($row::EXCUSE)]);
            $this->news->edited($payee, $row->date->toDateString());
        });
    }

    /** the working days of a month nobody entered anything for, latest first, from the day attendance counts; a person whose pay of the month is approved
     *  is left out, nothing can be entered any more. @return array<int, array{date:string, people:array<int, array{type:string, id:int, name:string}>}> */
    public function missing(string $month): array
    {
        $who = collect();
        $kinds = ['teacher' => Teacher::class] + (app(ModuleGate::class)->allows(Tenancy::current(), 'hr_payroll') ? ['staff' => StaffMember::class] : []);   // the staff list belongs to the pay module
        foreach ($kinds as $type => $model)
            foreach ($model::where('status', '!=', 'inactive')->orderBy('id')->pluck('id') as $id) $who->push((object) ['payee_type' => $type, 'payee_id' => (int) $id]);
        $names = PayeeNames::of($who);
        $days = [];
        foreach ($who as $p) {
            if ($this->freeze->holds($p->payee_type, $p->payee_id, $month . '-01')) continue;
            foreach ($this->summary->unmarked($p->payee_type, $p->payee_id, $month) as $date) $days[$date][] = ['type' => $p->payee_type, 'id' => $p->payee_id, 'name' => $names["{$p->payee_type}:{$p->payee_id}"] ?? ''];
        }
        krsort($days);
        return array_map(fn ($date, $people) => ['date' => $date, 'people' => $people], array_keys($days), $days);
    }

    /** @return string[] the own records of a person who is not an admin */
    private function ownIds(User $by): array
    {
        if ($by->getRawOriginal('role') === 'admin') return [];
        return [...Teacher::withTrashed()->where('user_id', $by->id)->pluck('id')->map(fn ($i) => "teacher:{$i}"), ...StaffMember::withTrashed()->where('user_id', $by->id)->pluck('id')->map(fn ($i) => "staff:{$i}")];
    }
}
