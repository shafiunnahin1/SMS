<?php

namespace App\Jobs;

use App\Models\{Institution, MobileDevice, User};
use App\Services\Push\{FcmClient, Push};
use App\Services\{DomainService, SmsService};
use App\Support\Tenancy;
use App\Traits\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

// D273 RM.5, D378 WPUSH.1: one event to every active phone and browser of one person, one message per phone. A phone that Google could not take now is tried again
// by a new job of its own, so a phone already reached never gets the message twice. When the institution chose push instead of SMS
// the job carries that SMS and sends it once it is clear that no phone was reached; a browser alone does not count, it may be a shared computer.
class SendPushJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 1;

    /** @param  int[]|null  $deviceIds  null = every active phone (the first try) */
    public function __construct(public int $userId, public string $type, public string $notificationId, int $institutionId, public ?array $sms = null,
        public ?array $deviceIds = null, public int $try = 1)
    {
        $this->institutionId = $institutionId;
        $this->onQueue($type === 'emergency_alert' ? 'sms' : 'notifications');      // CPL.3: never behind a long campaign
    }

    public function handle(FcmClient $fcm, Push $push, SmsService $languages): void
    {
        $u = User::inTenant()->find($this->userId);
        $again = [];
        $phoneAgain = false;
        if ($u && $push->allows($u, $this->type)) {
            $loc = $languages->localeFor($u, Tenancy::current());
            $event = Push::eventOf($this->type);
            $title = __("push.{$event}_title", [], $loc);
            $body = __("push.{$event}_body", [], $loc);
            if (in_array($this->type, Push::BELL_WORDS, true) && $row = $u->notifications()->find($this->notificationId)) [$title, $body] = [$row->data['title'] ?? $title, $row->data['body'] ?? $body];
            $phones = MobileDevice::where('user_id', $u->id)->whereNull('revoked_at')->whereNotNull('push_token')
                ->when($this->deviceIds !== null, fn ($q) => $q->whereIn('id', $this->deviceIds))->orderBy('id')->get();
            // a browser opens the message on the person's own institution's address
            $link = $phones->contains(fn ($p) => $p->isBrowser()) ? app(DomainService::class)->primaryUrl(Tenancy::current()) . '/notifications/open/' . $this->notificationId : null;
            foreach ($phones as $phone) {
                $result = $fcm->send($phone->push_token, $title, $body, ['notification_id' => $this->notificationId, 'type' => $this->type], $phone->isBrowser() ? $link : null, in_array($this->type, Push::DATA_ONLY, true), $phone->hasAlerts());
                Log::info('push', ['type' => $this->type, 'device_id' => $phone->id, 'result' => $result, 'try' => $this->try]);
                if ($result === FcmClient::SENT && !$phone->isBrowser()) $this->sms = null;   // reached: no SMS instead
                if ($result === FcmClient::RETRY) {
                    $again[] = $phone->id;
                    $phoneAgain = $phoneAgain || !$phone->isBrowser();
                }
                // only the token that was refused: the app may have registered a new one meanwhile
                if ($result === FcmClient::GONE) MobileDevice::whereKey($phone->id)->where('push_token', $phone->push_token)->update(['push_token' => null, 'push_token_updated_at' => now()]);
            }
        }
        $waits = (array) config('services.fcm.retry_after');
        $more = $again && isset($waits[$this->try - 1]);
        $held = $more && $phoneAgain ? $this->sms : null;   // the SMS waits only while a phone may still be reached
        if ($more) self::dispatch($this->userId, $this->type, $this->notificationId, $this->institutionId, $held, $again, $this->try + 1)->delay((int) $waits[$this->try - 1]);
        if ($this->sms && !$held) $push->sms($this->sms);
    }

    /** the job itself broke: the person still gets the SMS that was held for them */
    public function failed(?\Throwable $e): void
    {
        $i = $this->sms ? Institution::find($this->institutionId) : null;
        if ($i) Tenancy::as($i, fn () => app(Push::class)->sms($this->sms));
    }
}
