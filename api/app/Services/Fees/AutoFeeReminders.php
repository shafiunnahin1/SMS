<?php

namespace App\Services\Fees;

use App\Jobs\AutoFeeReminderJob;
use App\Models\{AuditLog, Enrollment, FeeReminderStudent, SmsCampaign};
use App\Services\InstitutionSettings;
use App\Support\Tenancy;
use Carbon\{Carbon, CarbonInterface};
use Illuminate\Support\Facades\{Cache, DB};

/**
 * D377 (3) DUE.2: the reminders that go by themselves on one or two days of the month. Off until the admin switches them on. The settings are
 * institutions.settings.fee_reminder; the chosen and the left out students are fee_reminder_students. The sending itself is FeeReminders.
 */
class AutoFeeReminders
{
    private const ZONE = 'Asia/Dhaka';
    private const LATE_HOURS = 2;      // a scheduler that was down still sends within this time, later that day is skipped
    private const DEFAULTS = ['on' => false, 'days' => [10], 'hour' => 10, 'who' => 'all', 'sms' => false, 'sms_days' => FeeReminders::DAYS, 'since' => null];

    public static function settings(): array
    {
        return array_merge(self::DEFAULTS, array_intersect_key((Tenancy::current()->settings ?? [])['fee_reminder'] ?? [], self::DEFAULTS));
    }

    /** @param array{on: bool, days: int[], hour: int, who: string, sms: bool, sms_days: int} $d */
    public function save(array $d): void
    {
        sort($d['days']);
        $new = ['days' => array_values(array_map('intval', $d['days'])), 'since' => now()->toIso8601String()] + $d;      // an hour of today that has passed is not made up for
        app(InstitutionSettings::class)->merge(Tenancy::current(), ['fee_reminder' => $new]);
        AuditLog::record('fee_reminder.settings', Tenancy::current(), ['on' => $new['on'], 'days' => $new['days'], 'hour' => $new['hour'], 'who' => $new['who'], 'sms' => $new['sms'], 'sms_days' => $new['sms_days']]);
    }

    /** @param int[] $ids @param ?string $choice include | exclude | null (neither) */
    public function choose(array $ids, ?string $choice, int $by): void
    {
        DB::transaction(function () use ($ids, $choice, $by) {
            FeeReminderStudent::whereIn('student_id', $ids)->delete();
            if ($choice) foreach (array_unique($ids) as $id) FeeReminderStudent::create(['student_id' => $id, 'choice' => $choice, 'created_by' => $by]);
            AuditLog::record('fee_reminder.choice', Tenancy::current(), ['students' => count(array_unique($ids)), 'choice' => $choice ?? 'none']);
        });
    }

    /** @return array<int, string> student => include | exclude */
    public static function choices(): array { return FeeReminderStudent::pluck('choice', 'student_id')->all(); }

    public function view(): array
    {
        $s = self::settings();
        return ['settings' => array_diff_key($s, ['since' => 1]), 'next_at' => $s['on'] ? $this->next($s)?->toIso8601String() : null,
            'chosen' => FeeReminderStudent::with('student.user:id,name')->orderBy('id')->get()->map(fn ($r) => ['id' => $r->student_id, 'name' => $r->student?->user?->name, 'choice' => $r->choice])->all()];
    }

    private function next(array $s): ?CarbonInterface
    {
        $now = Carbon::now(self::ZONE);
        foreach ([0, 1] as $month) {
            foreach ($s['days'] as $day) {
                $at = $now->copy()->startOfMonth()->addMonths($month)->day($day)->setTime($s['hour'], 0);
                if ($at->gt($now)) return $at;
            }
        }
        return null;
    }

    /** @return int[] the students it is for; whether they owe anything is worked out later */
    public function students(): array
    {
        $choice = self::choices();
        $all = Enrollment::where('status', 'active')->whereHas('student', fn ($q) => $q->where('status', 'active'))->distinct()->pluck('student_id')->map(fn ($id) => (int) $id)->all();
        $only = self::settings()['who'] === 'ticked';
        return array_values(array_filter($all, fn ($id) => $only ? ($choice[$id] ?? null) === 'include' : ($choice[$id] ?? null) !== 'exclude'));
    }

    /** every five minutes: is it the day and the hour? One run for each such hour, whatever happens. */
    public function due(): bool
    {
        $s = self::settings();
        if (!$s['on']) return false;
        $now = Carbon::now(self::ZONE);
        $slot = $now->copy()->setTime($s['hour'], 0);
        if (!in_array($now->day, $s['days'], true) || $now->lt($slot) || $now->gte($slot->copy()->addHours(self::LATE_HOURS)) || ($s['since'] && $slot->lt(Carbon::parse($s['since'])))) return false;
        $id = Tenancy::current()->id;
        if (!Cache::add("fee-reminder-auto:{$id}:{$slot->toDateString()}", 1, 86400)) return false;
        // the cache was emptied meanwhile: the run itself is the proof
        if (self::done($slot->toDateString())) return false;
        AutoFeeReminderJob::dispatch($id, $slot->toDateString());
        return true;
    }

    /** has the run of this day been made */
    public static function done(string $day): bool { return SmsCampaign::where('kind', 'reminder')->where('audience->auto', $day)->exists(); }
}
