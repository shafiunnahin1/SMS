<?php

namespace App\Jobs;

use App\Models\{MobileDevice, User};
use App\Services\Calendar\Alarms;
use App\Services\Push\FcmClient;
use App\Traits\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\{Cache, Log};

// D386 (4) WAKE.1: gives the phones their new alarm list without a sound; an empty list stops the alarm. Nothing of the list is logged.
class SendAlarmsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public const CHUNK = 50;

    /**
     * @param  int[]|null  $userIds  null = everybody
     * @param  int[]|null  $deviceIds  only these phones: a part of everybody, or the ones Google did not take at the last try
     */
    public function __construct(int $institutionId, public ?array $userIds = null, public ?array $deviceIds = null, public int $try = 1)
    {
        $this->institutionId = $institutionId;
        $this->onQueue('notifications');
    }

    public function handle(Alarms $alarms, FcmClient $fcm): void
    {
        if ($this->userIds === null && $this->deviceIds === null) Cache::forget(Alarms::waiting($this->institutionId));   // a change from here on needs a new list
        $phones = $alarms->phones($this->userIds)->when($this->deviceIds !== null, fn ($q) => $q->whereIn('id', $this->deviceIds))->orderBy('user_id')->get()->filter->hasAlerts()->values();
        if ($this->deviceIds === null && $phones->count() > self::CHUNK) {
            foreach ($phones->pluck('id')->chunk(self::CHUNK) as $part) self::dispatch($this->institutionId, null, $part->values()->all());
            return;
        }
        $users = User::inTenant()->whereIn('id', $phones->pluck('user_id')->unique())->get()->keyBy('id');
        $lists = [];
        $again = [];
        foreach ($phones as $phone) {
            if (!$u = $users->get($phone->user_id)) continue;
            $result = $fcm->silent($phone->push_token, ['type' => 'alarms', 'at' => $lists[$u->id] ??= json_encode($alarms->times($u))], 'alarms');
            Log::info('alarms', ['device_id' => $phone->id, 'result' => $result, 'try' => $this->try]);
            if ($result === FcmClient::RETRY) $again[] = $phone->id;
            // only the token that was refused: the app may have registered a new one meanwhile
            if ($result === FcmClient::GONE) MobileDevice::whereKey($phone->id)->where('push_token', $phone->push_token)->update(['push_token' => null, 'push_token_updated_at' => now()]);
        }
        $waits = (array) config('services.fcm.retry_after');
        if ($again && isset($waits[$this->try - 1])) self::dispatch($this->institutionId, null, $again, $this->try + 1)->delay((int) $waits[$this->try - 1]);
    }
}
