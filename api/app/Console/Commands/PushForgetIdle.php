<?php

namespace App\Console\Commands;

use App\Services\Push\PushPhones;
use Illuminate\Console\Command;

// D365 (3) PUSH.1: a phone on which the app was not opened for 90 days gets no more push; opening the app registers it again
class PushForgetIdle extends Command
{
    protected $signature = 'push:forget-idle';
    protected $description = 'Forget the push token of phones on which the app was not opened for a long time';

    public function handle(PushPhones $phones): int
    {
        $this->info('push tokens forgotten: ' . $phones->forgetIdle((int) config('auth_policy.mobile.idle_days')));
        return self::SUCCESS;
    }
}
