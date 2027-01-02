<?php

namespace App\Services\Presence;

use App\Jobs\SendPushJob;
use App\Models\MobileDevice;
use App\Services\Notifications\Bell;
use App\Services\Push\Push;
use App\Support\Tenancy;
use Carbon\CarbonImmutable;

// D383 (4), (13) WIFI.2: on a working day, 30 minutes before the start time (or at 8:00), a person whose phone says that its permission or
// its location is off, or who had a silent phone on the last working day, is told once. Never in the trial, on a leave, when the day
// has an entry, or to someone who gives attendance by hand. Only a person with an approved Android phone, and only that phone.
class PresenceReminder
{
    private const BEFORE = 30;      // minutes
    private const WINDOW = 60;      // later than this it is not worth it today (the server was down)

    public function __construct(private PresenceSettings $settings, private PresencePeople $people, private PresenceReview $review, private Bell $bell, private Push $push) {}

    /** @return int how many people were told */
    public function run(): int
    {
        $settings = $this->settings->all();
        $now = CarbonImmutable::now(PresencePeople::ZONE);
        $date = $now->toDateString();
        if ($settings['mode'] !== 'on') return 0;
        $due = array_filter(['teacher', 'staff'], function ($type) use ($settings, $now, $date) {
            $start = $this->settings->start($type, $settings, $date);
            $at = $start ? CarbonImmutable::parse("{$date} {$start}", PresencePeople::ZONE)->subMinutes(self::BEFORE) : CarbonImmutable::parse("{$date} 08:00", PresencePeople::ZONE);
            return $now->gte($at) && $now->lt($at->addMinutes(self::WINDOW));
        });
        if (!$due || !$this->people->workingDay($date)) return 0;
        $people = array_filter($this->people->all(), fn ($who) => in_array($who[0], $due, true));
        $silent = array_column($this->review->silent($people), 'phone_id');
        $told = 0;
        foreach (MobileDevice::phones()->where('attendance_status', 'approved')->whereNull('revoked_at')->whereIn('user_id', array_keys($people))->get() as $phone) {
            [$type, $payee] = $people[$phone->user_id];
            $what = in_array($phone->id, $silent, true) ? 'presence_silent' : (PresenceReview::phone($phone) === 'off' ? 'presence_off' : null);
            if (!$what || PresencePeople::byHand($payee->user) || $this->people->onLeave($type, $payee, $date)
                || PresenceDay::model($type)::where($type . '_id', $payee->id)->whereDate('date', $date)->exists()) continue;
            $u = $payee->user()->first();
            $row = $this->bell->renew($u, $what, "bell.{$what}", [], 'presence_off');   // one row for both, so nobody is told twice a day
            if (!$row) continue;
            $told++;
            if ($phone->push_token && $this->push->allows($u, $what)) SendPushJob::dispatch($u->id, $what, $row, Tenancy::current()->id, null, [$phone->id])->afterCommit();
        }
        return $told;
    }
}
