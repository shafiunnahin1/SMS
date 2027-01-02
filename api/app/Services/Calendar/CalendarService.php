<?php

namespace App\Services\Calendar;

use App\Models\{Enrollment, Exam, Holiday, InstitutionEvent, Student, User};
use App\Support\WeeklyHoliday;

// D213 CAL.2: one month of the calendar - holidays, exams, events and the weekly holiday. Students and parents see the exams and
// events of their (children's) programs; the public view shows only events marked public for everyone, and no names of people.
class CalendarService
{
    /** programs of a student user or of a parent's children (active enrollments) */
    public function programsOf(User $u): array
    {
        $students = $this->studentsOf($u);
        return $students->isEmpty() ? [] : Enrollment::whereIn('student_id', $students)->where('status', 'active')->distinct()->pluck('program_id')->map(fn ($p) => (int) $p)->all();
    }

    private function studentsOf(User $u): \Illuminate\Support\Collection
    {
        return match ($u->role) {
            'student' => Student::where('user_id', $u->id)->pluck('id'),
            'parent' => Student::whereHas('parents', fn ($q) => $q->whereKey($u->id))->pluck('id'),
            default => collect(),
        };
    }

    /** D386 (2): whose hours the reader sees; the classes of a student or of a parent's children by name */
    private function hoursOf(?string $role, array $programs): array
    {
        if ($role === 'teacher') return [['teacher', null, null]];
        if (!in_array($role, ['student', 'parent'], true)) return [];
        $names = \App\Models\Program::whereIn('id', $programs)->orderBy('id')->pluck('name', 'id');
        return $names->map(fn ($name, $id) => ['student', (int) $id, $names->count() > 1 ? $name : null])->values()->all();
    }

    public function month(string $month, ?User $u): array
    {
        $from = $month . '-01';
        $to = date('Y-m-t', strtotime($from));
        $role = $u?->role;
        $programs = $u ? $this->programsOf($u) : [];
        $own = in_array($role, ['student', 'parent'], true);

        $holidays = Holiday::whereBetween('date', [$from, $to])->orderBy('date')->get()
            ->map(fn ($h) => ['date' => $h->date->toDateString(), 'title' => $h->title, 'type' => $h->type])->values();
        $exams = Exam::with('program:id,name')->whereNotNull('start_date')->where('start_date', '<=', $to)->where(fn ($q) => $q->where('end_date', '>=', $from)->orWhere(fn ($w) => $w->whereNull('end_date')->where('start_date', '>=', $from)))
            ->when($own, fn ($q) => $q->forStudents($this->studentsOf($u)))->orderBy('start_date')->get()
            ->map(fn ($e) => ['id' => $e->id, 'name' => $e->name, 'program' => $e->program?->name, 'start_date' => $e->start_date?->toDateString(), 'end_date' => ($e->end_date ?? $e->start_date)?->toDateString()])->values();
        $events = InstitutionEvent::whereBetween('event_date', [$from, $to])
            ->when($u, fn ($q) => $q->for($role, $programs), fn ($q) => $q->where('target_audience', 'all')->where('is_public', true))
            ->orderBy('event_date')->orderBy('start_time')->get()
            ->map(fn ($e) => ['id' => $e->id, 'title' => $e->title, 'type' => $e->type, 'date' => $e->event_date->toDateString(), 'start_time' => $e->start_time ? substr($e->start_time, 0, 5) : null,
                'end_time' => $e->end_time ? substr($e->end_time, 0, 5) : null, 'venue' => $e->venue])->values();
        return ['month' => $month, 'holidays' => $holidays, 'exams' => $exams, 'events' => $events, 'weekly_holidays' => WeeklyHoliday::days(),
            'hours' => $u ? app(Hours::class)->month($from, $to, $this->hoursOf($role, $programs)) : []];
    }
}
