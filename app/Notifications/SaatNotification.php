<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * One notification of the header bell, stored in the notifications table (App\Support\Notifications sends them):
 * type (time-in, time-out, upcoming, security), title, body and the page it opens (href).
 */
class SaatNotification extends Notification
{
    use Queueable;

    public function __construct(public string $kind, public string $title, public string $body = '', public ?string $href = null) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return ['type' => $this->kind, 'title' => $this->title, 'body' => $this->body, 'href' => $this->href];
    }
}
