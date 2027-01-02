<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

// D281 CDM.3: one bought domain. Dollar prices, the rate and ledger ids stay on the server for the institution;
// the Super Admin list adds the institution and the dollar price.
class DomainPurchaseResource extends JsonResource
{
    public function toArray($request): array
    {
        $failure = $this->failure_reason;
        return [
            'id'                 => $this->id,
            'domain'             => $this->domain,
            'status'             => $this->status,
            'amount'             => (string) $this->amount,
            'expires_at'         => $this->expires_at?->toIso8601String(),
            'auto_renew'         => (bool) $this->auto_renew,
            'renewal_amount'     => $this->renewal_amount !== null ? (string) $this->renewal_amount : null,
            'renewal_paid_at'    => $this->renewal_paid_at?->toIso8601String(),
            'renewal_skipped_at' => $this->renewal_skipped_at?->toIso8601String(),
            'removed'            => $failure === \App\Services\DomainPurchaseService::REMOVED,
            'failure_reason'     => $failure,
            'created_at'         => $this->created_at?->toIso8601String(),
            $this->mergeWhen($request->is('api/v1/super/*'), fn () => [
                'institution' => $this->whenLoaded('institution', fn () => ['id' => $this->institution->id, 'name' => $this->institution->name, 'slug' => $this->institution->slug]),
                'usd_price'   => (string) $this->usd_price,
                'usd_rate'    => (string) $this->usd_rate,
                'fee'         => (string) $this->fee,
            ]),
        ];
    }
}
