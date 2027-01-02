<?php

namespace App\Services\Attendance;

use App\Exceptions\BusinessException;
use App\Models\{Attendance, Batch, Enrollment, Holiday};
use App\Support\{BanglaFormat, SectionName, WeeklyHoliday};
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

// D403 ATS.1: what a monthly attendance sheet holds. The weekly holidays and the other holidays of the academic calendar get no column
// (the cells stay large); they are named in a line above the table. The letters are the same in every language.
class MonthSheet
{
    public const LETTERS = ['present' => 'P', 'absent' => 'A', 'late' => 'Lt', 'leave' => 'Lv'];

    private const BLANK_ROWS = 5;    // for students admitted during the month
    private const ONE_PAGE = 30;     // so many rows still fit one page
    private const PER_PAGE = 26;     // a longer list: rows on a page

    /** every section of the same class and academic year that is running or to come */
    public function sections(Batch $batch): Collection
    {
        return Batch::where('program_id', $batch->program_id)->where('academic_year_id', $batch->academic_year_id)
            ->where(fn ($q) => $q->whereIn('status', ['upcoming', 'running'])->orWhere('id', $batch->id))->orderBy('group_id')->orderBy('name')->orderBy('id')->get();
    }

    /** @return array<int, array> one per section; of several, a section without students is left out */
    public function sheets(Collection $batches, string $month, bool $filled): array
    {
        $start = CarbonImmutable::parse($month . '-01');
        $range = [$start->toDateString(), $start->endOfMonth()->toDateString()];
        $holidays = Holiday::whereBetween('date', $range)->orderBy('date')->get(['date', 'title'])->mapWithKeys(fn ($h) => [$h->date->day => $h->title])->all();
        $days = $weekly = [];
        for ($d = 1; $d <= $start->daysInMonth; $d++) {
            $date = $start->setDay($d);
            if (WeeklyHoliday::on($date->toDateString())) $weekly[$date->dayOfWeekIso][] = $d;
            elseif (!isset($holidays[$d])) $days[$d] = $date->dayOfWeekIso;
        }
        if (!$days) throw new BusinessException('no class day in this month', 'no_class_days', 422);

        $ids = $batches->pluck('id');
        $students = Enrollment::whereIn('batch_id', $ids)->where('status', 'active')->with('student.user:id,name')
            ->orderByRaw('roll_no IS NULL')->orderBy('roll_no')->orderBy('id')->get()->groupBy('batch_id');
        $marks = [];
        if ($filled) foreach (Attendance::whereIn('batch_id', $ids)->whereBetween('date', $range)->get(['batch_id', 'student_id', 'date', 'status']) as $a) {
            $marks[$a->batch_id][$a->student_id][$a->date->day] = self::LETTERS[$a->status] ?? '';
        }
        $batches->each(fn (Batch $b) => $b->loadMissing('teacher.user:id,name'));

        $common = ['month' => $this->month($start), 'days' => $days, 'holidays' => $this->holidayLine($weekly, $holidays), 'filled' => $filled];
        return $batches->filter(fn (Batch $b) => $batches->count() === 1 || $students->has($b->id))->map(fn (Batch $b) => $common + [
            'title' => SectionName::title($b), 'teacher' => $b->teacher?->user?->name, 'count' => count($students[$b->id] ?? []),
            'pages' => $this->pages(collect($students[$b->id] ?? [])->map(fn ($e) => ['roll' => $e->roll_no, 'name' => $e->student?->user?->name ?? $e->student?->student_id,
                'marks' => $marks[$b->id][$e->student_id] ?? []])->all()),
        ])->values()->all();
    }

    /** the rows with the empty ones after them, spread evenly so that no page holds only a rest */
    private function pages(array $rows): array
    {
        for ($i = 0; $i < self::BLANK_ROWS; $i++) $rows[] = ['roll' => null, 'name' => null, 'marks' => []];
        $n = count($rows);
        return array_chunk($rows, $n <= self::ONE_PAGE ? $n : (int) ceil($n / ceil($n / self::PER_PAGE)));
    }

    private function month(CarbonImmutable $start): string
    {
        return __('pdf.attendance_sheet.months')[$start->month - 1] . ' ' . self::n($start->year);
    }

    /** "Weekly (Friday) 5, 12, 19, 26 · 21 Shaheed Day": neighbouring days of one holiday are written as a range */
    private function holidayLine(array $weekly, array $holidays): array
    {
        ksort($weekly);
        $line = [];
        foreach ($weekly as $iso => $days) $line[] = __('pdf.attendance_sheet.weekly', ['day' => __('pdf.attendance_sheet.weekdays')[$iso - 1]]) . ' ' . implode(', ', array_map(self::n(...), $days));
        $runs = [];
        foreach ($holidays as $d => $title) {
            $last = array_key_last($runs);
            if ($last !== null && $runs[$last][2] === $title && $runs[$last][1] === $d - 1) $runs[$last][1] = $d;
            else $runs[] = [$d, $d, $title];
        }
        foreach ($runs as [$from, $to, $title]) $line[] = self::n($from) . ($to > $from ? '–' . self::n($to) : '') . ' ' . $title;
        return $line;
    }

    /** a number in the language of the page */
    public static function n(string|int|null $v): string
    {
        return app()->getLocale() === 'bn' ? BanglaFormat::digits((string) $v) : (string) $v;
    }
}
