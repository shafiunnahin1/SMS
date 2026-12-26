<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;

// D365 PUSH.3: which of these people already have a message of this kind about this thing in their bell
final class Notified
{
    /** @param int[] $userIds of the bound institution; @return int[] */
    public static function users(array $userIds, string $type, string $dataKey, int $value): array
    {
        $own = User::inTenant()->whereIn('id', $userIds)->pluck('id');   // D25: the notifications table has no institution of its own
        return DatabaseNotification::where('notifiable_type', (new User)->getMorphClass())->whereIn('notifiable_id', $own)
            ->where('data->type', $type)->where("data->data->{$dataKey}", $value)->distinct()->pluck('notifiable_id')->map(fn ($id) => (int) $id)->all();
    }
}
