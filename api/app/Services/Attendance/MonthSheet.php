<?php

namespace App\Services\Attendance;

use App\Exceptions\BusinessException;
use App\Models\{Attendance, Batch, Enrollment, Holiday};
use App\Support\{BanglaFormat, SectionName, WeeklyHoliday};
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

// D403 ATS.1, ATS.2: what a monthly attendance sheet and the month report hold. On the sheet the weekly holidays and the other holidays of the academic calendar get no column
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
        $c = $this->calendar($month);
        if (!$c['days']) throw new BusinessException('no class day in this month', 'no_class_days', 422);
        return array_map(fn (array $s) => ['days' => $c['days'], 'filled' => $filled, 'pages' => $this->pages($s['rows'])] + $s, $this->lists($batches, $c, $filled));
    }

    /** ATS.2: every day of the month with the saved attendance, each student's totals and rate; a day not taken stays empty and counts for nothing */
    public function report(Collection $batches, string $month): array
    {
        $c = $this->calendar($month);
        $days = [];
        for ($d = 1; $d <= $c['start']->daysInMonth; $d++) {
            $iso = $c['start']->setDay($d)->dayOfWeekIso;
            $days[] = ['day' => $d, 'weekday' => $iso, 'off' => $c['titles'][$d] ?? (isset($c['days'][$d]) ? null : __('pdf.attendance_sheet.weekly', ['day' => __('pdf.attendance_sheet.weekdays')[$iso - 1]]))];
        }
        $sections = array_map(fn (array $s) => ['rows' => array_map(fn (array $r) => $r + self::totals($r['marks']), $s['rows'])] + $s
            + ['taken' => count(array_unique(array_merge([], ...array_map(fn ($r) => array_keys($r['marks']), $s['rows']))))], $this->lists($batches, $c, true));
        return ['days' => $days, 'holidays' => $c['holidays'], 'sections' => $sections];
    }

    /** the report's sections as pages of the paper */
    public function reportPages(array $report): array
    {
        return array_map(fn (array $s) => ['report' => true, 'pages' => $this->pages($s['rows'], 0),
            'days' => array_column($report['days'], 'weekday', 'day'), 'off' => array_filter(array_column($report['days'], 'off', 'day'))] + $s, $report['sections']);
    }

    /** the rate as in AttendanceService::getBatchReport: present of the days taken */
    private static function totals(array $marks): array
    {
        $n = array_count_values($marks);
        $sum = array_map(fn ($letter) => $n[$letter] ?? 0, self::LETTERS);
        $all = count($marks);
        return $sum + ['total_days' => $all, 'percentage' => $all ? round($sum['present'] / $all * 100, 2) : 0];
    }

    /** the month of the academic calendar: `days` = the class days (day => ISO weekday), `titles` = the named holidays */
    private function calendar(string $month): array
    {
        $start = CarbonImmutable::parse($month . '-01');
        $titles = Holiday::whereBetween('date', self::range($start))->orderBy('date')->get(['date', 'title'])->mapWithKeys(fn ($h) => [$h->date->day => $h->title])->all();
        $days = $weekly = [];
        for ($d = 1; $d <= $start->daysInMonth; $d++) {
            $date = $start->setDay($d);
            if (WeeklyHoliday::on($date->toDateString())) $weekly[$date->dayOfWeekIso][] = $d;
            elseif (!isset($titles[$d])) $days[$d] = $date->dayOfWeekIso;
        }
        return ['start' => $start, 'days' => $days, 'titles' => $titles, 'holidays' => $this->holidayLine($weekly, $titles)];
    }

    /** the sections with their active students by roll and, if asked, the saved attendance as letters */
    private function lists(Collection $batches, array $calendar, bool $filled): array
    {
        $ids = $batches->pluck('id');
        $students = Enrollment::whereIn('batch_id', $ids)->where('status', 'active')->with('student.user:id,name')
            ->orderByRaw('roll_no IS NULL')->orderBy('roll_no')->orderBy('id')->get()->groupBy('batch_id');
        $marks = [];
        if ($filled) foreach (Attendance::whereIn('batch_id', $ids)->whereBetween('date', self::range($calendar['start']))->orderBy('date')->get(['batch_id', 'student_id', 'date', 'status']) as $a) {
            if (isset(self::LETTERS[$a->status])) $marks[$a->batch_id][$a->student_id][$a->date->day] = self::LETTERS[$a->status];
        }
        $batches->each(fn (Batch $b) => $b->loadMissing('teacher.user:id,name'));
        return $batches->filter(fn (Batch $b) => $batches->count() === 1 || $students->has($b->id))->map(fn (Batch $b) => [
            'id' => $b->id, 'title' => SectionName::title($b), 'teacher' => $b->teacher?->user?->name, 'count' => count($students[$b->id] ?? []),
            'month' => $this->month($calendar['start']), 'holidays' => $calendar['holidays'],
            'rows' => collect($students[$b->id] ?? [])->map(fn ($e) => ['student_id' => $e->student_id, 'roll' => $e->roll_no, 'name' => $e->student?->user?->name ?? $e->student?->student_id,
                'marks' => $marks[$b->id][$e->student_id] ?? []])->all(),
        ])->values()->all();
    }

    private static function range(CarbonImmutable $start): array
    {
        return [$start->toDateString(), $start->endOfMonth()->toDateString()];
    }

    /** the rows with the empty ones after them, spread evenly so that no page holds only a rest */
    private function pages(array $rows, int $blank = self::BLANK_ROWS): array
    {
        for ($i = 0; $i < $blank; $i++) $rows[] = ['roll' => null, 'name' => null, 'marks' => []];
        $n = count($rows);
        if (!$n) return [[]];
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

    /** a rate with its decimals, on paper as on the screen: 66.67 */
    public static function rate(float|int $v): string
    {
        return implode('.', array_map(self::n(...), explode('.', (string) round($v, 2))));
    }
}
