<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

// In-app notification (the `notifications` table, read through $user->notifications() - never DatabaseNotification::all())
class GeneralNotification extends Notification
{
    /** the sender pushes this row to the phones itself (many people at once); otherwise Push::rowWritten does */
    public bool $bySender = false;

    public function __construct(private string $title, private string $body, private string $type, private array $data = []) {}

    public function pushedBySender(): static { $this->bySender = true; return $this; }

    public function type(): string { return $this->type; }

    public function via(object $notifiable): array { return ['database']; }

    public function toArray(object $notifiable): array
    {
        return ['type' => $this->type, 'title' => $this->title, 'body' => $this->body, 'data' => $this->data];
    }
}
