<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

// D270 CDM.1: one custom domain for its institution's admin. The Cloudflare hostname id stays on the server.
class InstitutionDomainResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'              => $this->id,
            'domain'          => $this->domain,
            'status'          => $this->status,
            'is_primary'      => (bool) $this->is_primary,
            'failure_reason'  => $this->failure_reason,
            'check_attempts'  => (int) $this->check_attempts,
            'last_checked_at' => $this->last_checked_at?->toIso8601String(),
            'dns_verified_at' => $this->dns_verified_at?->toIso8601String(),
            'activated_at'    => $this->activated_at?->toIso8601String(),
            'created_at'      => $this->created_at?->toIso8601String(),
            // the one DNS record the institution adds (D270 (1)): its host CNAMEs to the platform's target
            'dns'             => ['type' => 'CNAME', 'name' => $this->domain, 'value' => config('tenancy.cname_target')],
        ];
    }
}
