<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Something new for the header bell of these users (App\Support\Notifications::broadcast): sent at once over
 * Reverb on each user's private channel (App.Models.User.{id}, routes/channels.php), so their bell and notifications
 * page refresh without a reload. The notifications themselves are still built by App\Support\Notifications.
 */
class NotificationEvent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    /** @param  array<int, int>  $userIds */
    public function __construct(public array $userIds, public string $title, public string $body = '') {}

    public function broadcastOn(): array
    {
        return array_map(fn (int $id) => new PrivateChannel('App.Models.User.'.$id), array_values(array_unique($this->userIds)));
    }

    public function broadcastAs(): string
    {
        return 'notification.created';
    }

    public function broadcastWith(): array
    {
        return ['title' => $this->title, 'body' => $this->body];
    }
}
