<?php

namespace App\Services\Learner;

use App\Models\{PortalPageSetting, QbQuestionRead, QbStudentList, User};
use App\Services\Notifications\Bell;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

// D387 (2) QBL.2: at the reading time of a list its student is told by the bell and a push, never by SMS, and only while a question of
// the list is unread. A time on chosen weekdays moves on to its next day; a single one is taken off.
class ListReminder
{
    public const ZONE = 'Asia/Dhaka';
    private const LATE_HOURS = 12;      // after a longer stop of the server the moment is over: no message in the middle of another day

    public function __construct(private StudentPackService $packs, private Bell $bell) {}

    /** @param int[] $days ISO weekdays; @param string $time HH:MM in Bangladesh */
    public static function next(array $days, string $time, ?CarbonImmutable $after = null): CarbonImmutable
    {
        $after = ($after ?? CarbonImmutable::now())->setTimezone(self::ZONE);
        for ($d = 0; $d <= 7; $d++) {
            $at = $after->addDays($d)->setTimeFromTimeString($time);
            if ($at->gt($after) && in_array($at->dayOfWeekIso, $days, true)) return self::stored($at);
        }
        throw new \InvalidArgumentException('no weekday');
    }

    /** the same moment in the server's own zone: a column keeps the clock time it is given, without its zone */
    public static function stored(CarbonImmutable $at): CarbonImmutable { return $at->setTimezone(config('app.timezone')); }

    /** the lists of the bound institution whose time has come @return int how many students were told */
    public function sweep(): int
    {
        $n = 0;
        foreach (QbStudentList::whereNotNull('remind_at')->where('remind_at', '<=', now())->orderBy('id')->pluck('id') as $id) {
            try {
                $n += DB::transaction(fn () => $this->one($id));
            } catch (\Throwable $e) {
                report($e);             // one list never holds up the others
            }
        }
        return $n;
    }

    private function one(int $id): int
    {
        $list = QbStudentList::whereKey($id)->whereNotNull('remind_at')->where('remind_at', '<=', now())->lockForUpdate()->first();
        if (!$list) return 0;           // changed, or told by another run
        $at = $list->remind_at->toImmutable();
        $list->update($list->remind_days
            ? ['remind_at' => self::next($list->remind_days, $at->setTimezone(self::ZONE)->format('H:i'))]
            : ['remind_at' => null]);
        $user = User::inTenant()->whereKey($list->student_user_id)->where('role', 'student')->where('is_active', true)->first();
        if (!$user || $at->lt(now()->subHours(self::LATE_HOURS)) || $this->pageOff()) return 0;
        $left = $this->packs->visible($user)->whereIn('qb_questions.id', $list->items()->select('qb_question_id'))
            ->whereNotIn('qb_questions.id', QbQuestionRead::where('student_user_id', $user->id)->select('qb_question_id'))->count();
        if (!$left) return 0;
        return $this->bell->tell([$user->id], 'qb_list_due', $list->is_favourite ? 'bell.qb_list_due_favourites' : 'bell.qb_list_due',
            ['list' => $list->name, 'n' => $left], ['list_id' => $list->id], "qb-list:{$list->id}:{$at->getTimestamp()}");
    }

    /** the institution hid the question bank from its students (D322 (6)) */
    private function pageOff(): bool
    {
        return PortalPageSetting::where('portal', 'student')->where('page_key', 'question-bank')->value('mode') === 'off';
    }
}
