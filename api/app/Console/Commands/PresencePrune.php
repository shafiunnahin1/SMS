<?php

namespace App\Console\Commands;

use App\Models\PresenceEvent;
use App\Support\Tenancy;
use Illuminate\Console\Command;

// D383 (13): the raw joining and leaving events go after a year; the attendance rows, gaps and decisions stay
class PresencePrune extends Command
{
    protected $signature = 'presence:prune';
    protected $description = 'Delete raw router attendance events older than a year';

    public function handle(): int
    {
        $n = 0;
        Tenancy::each(function () use (&$n) { $n += PresenceEvent::where('received_at', '<', now()->subDays((int) config('presence.keep_days')))->delete(); });
        $this->info("pruned {$n}");
        return self::SUCCESS;
    }
}
