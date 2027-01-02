<?php

namespace App\Services\Hr;

use App\Exceptions\BusinessException;
use App\Models\{AuditLog, LeaveApplication, LeaveSubstitutionEvent, LeaveSubstitutionSlot, Teacher};
use App\Services\{InstitutionNames, PdfService};
use App\Support\{BanglaFormat, Tenancy};
use Carbon\Carbon;

/** D393 (3) LVF.3: a leave on paper, in the order of the owner's form, with room to sign by hand. A draft was never asked for: it has no paper. */
class LeaveApplicationPdf
{
    private const BLANK_ROWS = 3;

    public function __construct(private LeaveService $leaves) {}

    public function render(int $id, ?int $ownerId = null): string
    {
        $leave = LeaveApplication::forReviewers()->with(['user:id,name', 'staff', 'type:id,name'])->when($ownerId, fn ($q) => $q->where('user_id', $ownerId))->findOrFail($id);
        return app(PdfService::class)->render('pdf.leave-application', $this->data($leave));
    }

    public function data(LeaveApplication $leave): array
    {
        $asked = AuditLog::where('model', 'LeaveApplication')->where('model_id', $leave->id)->where('action', 'leave.requested')->orderBy('id')->value('created_at') ?? $leave->created_at;
        $asked = $asked ? Carbon::parse($asked) : null;
        $person = $leave->staff_id ? $leave->staff : Teacher::withTrashed()->where('user_id', $leave->user_id)->first();
        $over = in_array($leave->status, ['rejected', 'cancelled'], true);
        return ['leave' => $leave, 'issued' => app(InstitutionNames::class)->on(Tenancy::current(), $asked), 'over' => $over,
            'name' => $leave->staff_id ? $leave->staff?->name : $leave->user?->name, 'designation' => $person?->designation,
            'asked' => $asked ? $this->day($asked) : null, 'from' => $this->day($leave->from_date), 'to' => $this->day($leave->to_date),
            'covers' => $over ? null : $this->covers($leave), 'blank' => self::BLANK_ROWS,
            'balances' => $this->balances($leave), 'printed' => $this->day(now()), 'n' => fn ($v) => $this->digits($v)];
    }

    /** one line per substitute and answer, with their periods; the periods nobody has yet stand on one line with an empty name */
    private function covers(LeaveApplication $leave): array
    {
        $slots = LeaveSubstitutionSlot::where('leave_application_id', $leave->id)->where('status', '!=', 'cancelled')->orderBy('occurrence_date')->orderBy('source_start_time')->orderBy('id')
            ->with(['substituteTeacher.user:id,name', 'routine.batch:id,name', 'routine.subject:id,name'])->get();
        // how a confirmed one came to the class: the last of these events, as an approval writes one of its own after them
        $how = LeaveSubstitutionEvent::whereIn('leave_substitution_slot_id', $slots->pluck('id'))->whereIn('event_type', ['offer_accepted', 'cover_assigned', 'cover_replaced'])
            ->orderBy('version')->pluck('event_type', 'leave_substitution_slot_id');
        $rows = [];
        foreach ($slots as $s) {
            $state = match ($s->status) { 'confirmed' => ($how[$s->id] ?? null) === 'offer_accepted' ? 'accepted' : 'given', 'unassigned' => 'open', default => 'waiting' };
            $who = $state === 'open' ? null : $s->substitute_teacher_id;
            $rows["{$who}|{$state}"] ??= ['name' => $who ? $s->substituteTeacher?->user?->name : null, 'state' => $state, 'periods' => []];
            $rows["{$who}|{$state}"]['periods'][] = $this->digits($s->occurrence_date->format('d/m/Y') . ' ' . substr((string) $s->source_start_time, 0, 5) . '–' . substr((string) $s->source_end_time, 0, 5))
                . collect([$s->routine?->subject?->name, \App\Support\SectionName::title($s->routine?->batch)])->filter()->map(fn ($x) => " · {$x}")->implode('');
        }
        usort($rows, fn ($a, $b) => ($a['name'] === null) <=> ($b['name'] === null));
        return $rows;
    }

    /** the leave days of the year(s) of this leave, as of now; none when an old approval has no record of its days */
    private function balances(LeaveApplication $leave): array
    {
        try {
            return collect([$leave->from_date->year, $leave->to_date->year])->unique()->mapWithKeys(fn ($y) => [$y => $this->leaves->balance($leave->user_id, $leave->staff_id, $y)])->all();
        } catch (BusinessException) { return []; }
    }

    private function day(\Carbon\CarbonInterface $d): string { return BanglaFormat::longDate($d, app()->getLocale()); }

    private function digits(string|int $v): string { return app()->getLocale() === 'bn' ? BanglaFormat::digits($v) : (string) $v; }
}
