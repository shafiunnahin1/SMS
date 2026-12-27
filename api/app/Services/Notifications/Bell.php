<?php

namespace App\Services\Notifications;

use App\Jobs\SendBellJob;
use App\Models\User;
use App\Notifications\GeneralNotification;
use App\Services\{ModuleGate, SmsService};
use App\Services\Push\Push;
use App\Support\{NoticeCatalog, Tenancy};
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

// D365 BELL.1: one in-app row (the site bell) per person and message, whatever the SMS or push setting. Only active accounts of the
// bound institution are told (D25), each in their own language. The row's id is made from the message key and the person, so a job
// that runs again, or the same event told twice, never adds a second row.
class Bell
{
    /**
     * @param  int[]  $userIds
     * @param  string  $text  language key prefix: "{$text}_title" and "{$text}_body"
     * @param  string  $key  what makes this message one message, e.g. "notice:12"
     * @return int how many people got a new row
     */
    public function tell(array $userIds, string $type, string $text, array $vars, array $data, string $key): int
    {
        $i = Tenancy::current();
        $module = NoticeCatalog::MODULES[$type] ?? null;
        if (!$userIds || ($module && !app(ModuleGate::class)->allows($i, $module))) return 0;
        $n = 0;
        $push = app(Push::class);
        foreach (array_chunk(array_values(array_unique(array_map('intval', $userIds))), 500) as $ids) {
            $phones = $push->reachable($ids, $type);   // D365 PUSH.1
            foreach (User::inTenant()->whereIn('id', $ids)->where('is_active', true)->get() as $u) {
                $loc = app(SmsService::class)->localeFor($u, $i);
                $row = (new GeneralNotification(__("{$text}_title", $vars, $loc), __("{$text}_body", $vars, $loc), $type, $data))->pushedBySender();
                $row->id = self::rowId($i->id, $key, $u->id);
                try {
                    $u->notify($row);
                    $n++;
                    if (isset($phones[$u->id])) $push->tell($u, $type, $row->id);   // only with a new row, so a repeated job pushes nothing again
                } catch (UniqueConstraintViolationException) {
                    // already told
                }
            }
        }
        return $n;
    }

    /** D383 (4): a message that would come day after day is one row, written anew; null = already written today, or this person is not told */
    public function renew(User $u, string $type, string $text, array $data, string $key): ?string
    {
        $i = Tenancy::current();
        $module = NoticeCatalog::MODULES[$type] ?? null;
        if (!$u->is_active || (int) $u->institution_id !== (int) $i->id || ($module && !app(ModuleGate::class)->allows($i, $module))) return null;
        $id = self::rowId($i->id, $key, $u->id);
        $old = $u->notifications()->find($id);
        if ($old && $old->created_at->copy()->setTimezone('Asia/Dhaka')->isSameDay(now('Asia/Dhaka'))) return null;
        $loc = app(SmsService::class)->localeFor($u, $i);
        $row = (new GeneralNotification(__("{$text}_title", [], $loc), __("{$text}_body", [], $loc), $type, $data))->pushedBySender();
        $row->id = $id;
        DB::transaction(function () use ($old, $u, $row) {
            $old?->delete();
            $u->notify($row);
        });
        return $id;
    }

    private static function rowId(int $institution, string $key, int $user): string { return Uuid::uuid5(Uuid::NAMESPACE_URL, "bell:{$institution}:{$key}:{$user}")->toString(); }

    /** D377: who of these people got the message $key, and when each opened it (null = not yet) @return array<int, ?string> */
    public function readBy(array $userIds, string $key): array
    {
        $i = Tenancy::current();
        $of = [];
        foreach ($userIds as $id) $of[self::rowId($i->id, $key, (int) $id)] = (int) $id;
        $out = [];
        foreach (array_chunk(array_keys($of), 1000) as $ids) {
            foreach (DatabaseNotification::whereIn('id', $ids)->get(['id', 'read_at']) as $n) $out[$of[$n->id]] = $n->read_at?->toIso8601String();
        }
        return $out;
    }

    /** the same through the queue, once the surrounding transaction has committed: a bell problem never undoes the work
     *  itself. $at: not before this time */
    public function later(array $userIds, string $type, string $text, array $vars, array $data, string $key, ?\DateTimeInterface $at = null): void
    {
        if ($userIds) SendBellJob::dispatch(array_values($userIds), $type, $text, $vars, $data, $key, (int) Tenancy::current()->id)->delay($at)->afterCommit();
    }
}
