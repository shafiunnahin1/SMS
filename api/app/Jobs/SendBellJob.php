<?php

namespace App\Jobs;

use App\Services\Notifications\Bell;
use App\Traits\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

// D365 BELL.1: writes one message to its people's bells; running it again adds nothing (Bell makes the row ids from the key)
class SendBellJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 3;
    public array $backoff = [30, 120];

    public function __construct(public array $userIds, public string $type, public string $text, public array $vars, public array $data, public string $key, int $institutionId)
    {
        $this->institutionId = $institutionId;
    }

    public function handle(Bell $bell): void
    {
        $bell->tell($this->userIds, $this->type, $this->text, $this->vars, $this->data, $this->key);
    }
}
