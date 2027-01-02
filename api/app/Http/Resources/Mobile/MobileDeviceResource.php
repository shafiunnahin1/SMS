<?php

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// D273 RM.1: a phone as the API shows it. Never the token or the push token - only whether a push token is set.
class MobileDeviceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $current = app()->bound('mobile.device') ? app('mobile.device') : null;
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'platform' => $this->platform,
            'app_version' => $this->app_version,
            'has_push_token' => $this->push_token !== null,
            'last_seen_at' => $this->last_seen_at?->toIso8601String(),
            'last_sync_at' => $this->last_sync_at?->toIso8601String(),
            'revoked_at' => $this->revoked_at?->toIso8601String(),
            'is_current' => $current !== null && $current->id === $this->id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
