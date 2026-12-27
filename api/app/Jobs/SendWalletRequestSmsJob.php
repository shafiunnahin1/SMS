<?php

namespace App\Jobs;

use App\Models\{User, WalletRechargeRequest};
use App\Services\Auth\ActivationDelivery;
use App\Services\Sms\SmsGateway;
use App\Services\SmsService;
use App\Support\Tenancy;
use App\Traits\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

// D380 (5) WEX.1: one SMS to every active Super Admin about a manual wallet recharge request that waits for approval. It goes through the
// platform's universal account by the adapter itself (as D266): no wallet is charged and nothing is written to sms_logs; the log line
// holds ids only. An institution's requests past DAILY on one day are told by the bell and the push alone. One try: never twice.
class SendWalletRequestSmsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public const DAILY = 10;
    public int $tries = 1;

    public function __construct(int $institutionId, public int $requestId)
    {
        $this->institutionId = $institutionId;
        $this->onQueue('notifications');
    }

    public function handle(ActivationDelivery $platform, SmsService $sms, SmsGateway $gateway): void
    {
        if (!$platform->available()) return;                                                        // no real provider: bell and push only
        $r = WalletRechargeRequest::find($this->requestId);
        if (!$r || $r->status !== 'pending') return;
        if (WalletRechargeRequest::where('created_at', '>=', $r->created_at->copy()->startOfDay())->where('id', '<=', $r->id)->count() > self::DAILY) return;
        $name = Str::limit((string) Tenancy::current()->name, 40, '');
        $route = $sms->universalRoute();
        foreach (User::platform()->where('role', 'super_admin')->where('is_active', true)->whereNotNull('phone')->orderBy('id')->get() as $admin) {
            $loc = in_array($admin->locale, ['bn', 'en'], true) ? $admin->locale : config('app.locale');
            $text = __($r->user_id === null ? 'wallet.request_sms' : 'wallet.request_sms_student', ['institution' => $name,
                'amount' => $r->amount ?? __('wallet.request_sms_no_amount', [], $loc), 'method' => __('wallet.methods.' . $r->method, [], $loc)], $loc);
            $sent = (bool) rescue(fn () => $gateway->send($admin->phone, $text, $route['sid'], $route['key']), false, false);
            Log::info('wallet request sms', ['request_id' => $r->id, 'user_id' => $admin->id, 'sent' => $sent]);
        }
    }
}
