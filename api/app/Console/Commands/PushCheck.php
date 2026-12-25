<?php

namespace App\Console\Commands;

use App\Services\Push\FcmClient;
use Illuminate\Console\Command;

// D365 (11) PUSH.1: after the key file is put on the server (owner/set-push-key.sh) - does Google accept it? Sends no push, shows no key.
class PushCheck extends Command
{
    protected $signature = 'push:check';
    protected $description = 'Check that the Firebase key on the server works (sends nothing)';

    public function handle(FcmClient $fcm): int
    {
        $result = match (true) {
            !$fcm->configured() => 'not set: FCM_PROJECT_ID is empty or the key file is not where FCM_CREDENTIALS says',
            default => match ($fcm->signsIn()) { true => 'ok: Google accepts the key', false => 'refused: Google does not accept the key', null => 'no answer from Google; try again later' },
        };
        $this->line($result);
        return str_starts_with($result, 'ok') ? self::SUCCESS : self::FAILURE;
    }
}
