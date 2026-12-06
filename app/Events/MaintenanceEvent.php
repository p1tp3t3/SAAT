<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Maintenance mode changed (App\Support\Maintenance): sent at once over Reverb on the public "maintenance" channel,
 * so every open page (signed in or not) follows it: to the maintenance page when it starts, back when it ends.
 */
class MaintenanceEvent implements ShouldBroadcastNow
{
    use Dispatchable;

    /** @param  array<string, mixed>  $maintenance  App\Support\Maintenance::props() */
    public function __construct(public array $maintenance) {}

    public function broadcastOn(): array
    {
        return [new Channel('maintenance')];
    }

    public function broadcastAs(): string
    {
        return 'maintenance.updated';
    }

    public function broadcastWith(): array
    {
        return ['maintenance' => $this->maintenance];
    }
}
