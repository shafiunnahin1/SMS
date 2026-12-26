<?php

namespace App\Services;

use App\Jobs\SendSmsJob;
use App\Models\{Student, User};
use App\Notifications\GeneralNotification;
use App\Support\Tenancy;

// In-app + SMS, honouring the user's preferences (docs/templates/laravel-core-files.md "NotificationService").
// WhatsApp and mobile push are later releases (push / mobile app: R7).
class NotificationService
{
    /** $sms: the text of the SMS when it is worded apart from the notice (D374 CPL.1); null = the same text */
    public function notify(User $user, string $type, string $title, string $body, array $data = [], ?string $sms = null): void
    {
        $sms ??= $body;
        $prefs = $user->notification_preferences ?? [];

        $user->notify(new GeneralNotification($title, $body, $type, $data));          // in-app: always

        if (($prefs['sms'] ?? true) && ($prefs[$type] ?? true) && $user->phone) {
            // D208: a listed SMS event follows the institution's off / auto / manual choice; any other type (marks reminders) as before
            if (in_array($type, \App\Services\Sms\SmsEventPolicy::keys(), true)) app(\App\Services\Sms\SmsEventPolicy::class)->dispatch($type, $user->phone, $sms);
            else SendSmsJob::dispatch($user->phone, $sms, Tenancy::current()->id)->afterCommit();
        }
    }

    /** The primary parent of each student; `{name}` in the body becomes the student's name. Returns how many were notified. */
    public function notifyStudentsParents(array $studentIds, string $type, string $title, string $body): int
    {
        $sent = 0;
        foreach (Student::with('user')->whereIn('id', $studentIds)->get() as $student) {
            $parent = $student->primaryParent();
            if (!$parent) continue;
            $this->notify($parent, $type, $title, str_replace('{name}', $student->user?->name ?? $student->student_id, $body));
            $sent++;
        }
        return $sent;
    }
}
