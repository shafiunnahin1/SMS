<?php

namespace App\Jobs;

use App\Models\{PlatformPushDevice, User};
use App\Services\Push\{FcmClient, PlatformPush};
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

// D378 (5) WPUSH.3: one bell message to every browser of one of the platform's own people (they belong to no institution, so nothing is
// bound here). A busy browser is tried again by a new job of its own, as SendPushJob does for phones.
class SendPlatformPushJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    /** @param  int[]|null  $deviceIds  null = every browser (the first try) */
    public function __construct(public int $userId, public string $type, public string $notificationId, public ?array $deviceIds = null, public int $try = 1)
    {
        $this->onQueue('notifications');
    }

    public function handle(FcmClient $fcm, PlatformPush $push): void
    {
        $u = User::platform()->find($this->userId);
        if (!$u || !$push->allows($u, $this->type)) return;
        $loc = in_array($u->locale, ['bn', 'en', 'ar'], true) ? $u->locale : config('app.locale');
        [$title, $body] = [__("push_platform.{$this->type}_title", [], $loc), __("push_platform.{$this->type}_body", [], $loc)];
        $link = 'https://' . (array_values(config('tenancy.central_domains'))[0] ?? config('tenancy.base_domain')) . '/notifications/open/' . $this->notificationId;
        $again = [];
        foreach ($push->browsers($u)->when($this->deviceIds !== null, fn ($q) => $q->whereIn('id', $this->deviceIds))->orderBy('id')->get() as $browser) {
            $result = $fcm->send($browser->push_token, $title, $body, ['notification_id' => $this->notificationId, 'type' => $this->type], $link);
            Log::info('platform push', ['type' => $this->type, 'device_id' => $browser->id, 'result' => $result, 'try' => $this->try]);
            if ($result === FcmClient::RETRY) $again[] = $browser->id;
            // only the token that was refused: the browser may have registered a new one meanwhile
            if ($result === FcmClient::GONE) PlatformPushDevice::whereKey($browser->id)->where('push_token', $browser->push_token)->update(PlatformPush::none());
        }
        $waits = (array) config('services.fcm.retry_after');
        if ($again && isset($waits[$this->try - 1])) self::dispatch($this->userId, $this->type, $this->notificationId, $again, $this->try + 1)->delay((int) $waits[$this->try - 1]);
    }
}
