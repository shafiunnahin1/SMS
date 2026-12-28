<?php

namespace App\Jobs;

use App\Services\Notifications\CentralAnnouncer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

// D365 BELL.3: one message to the bells of people of the platform (they belong to no institution, so nothing is bound here)
class SendCentralBellJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;
    public array $backoff = [30, 120];

    public function __construct(public array $userIds, public string $type, public string $text, public array $vars, public array $data, public string $key) {}

    public function handle(CentralAnnouncer $central): void
    {
        $central->tell($this->userIds, $this->type, $this->text, $this->vars, $this->data, $this->key);
    }
}
