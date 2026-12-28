<?php

namespace App\Console\Commands;

use App\Models\PresenceEvent;
use App\Services\Presence\{PresenceDay, PresencePeople, PresenceSettings};
use App\Support\Tenancy;
use Illuminate\Console\Command;

// D383 (1) WIFI.1: a leaving counts only when the time away is over and it is known that the network was not down; this looks again
class PresenceSettle extends Command
{
    protected $signature = 'presence:settle';
    protected $description = 'Write the check-outs of the router attendance that are certain by now';

    public function handle(): int
    {
        Tenancy::each(function () {
            if (app(PresenceSettings::class)->mode() !== 'on') return;
            $dates = PresenceEvent::where('clock_suspect', false)->where('received_at', '>=', now()->subHours((int) config('presence.settle_hours')))->pluck('occurred_at')
                ->map(fn ($at) => PresencePeople::dateOf($at))->unique();
            foreach ($dates as $date) app(PresenceDay::class)->settle($date);
        });
        return self::SUCCESS;
    }
}
