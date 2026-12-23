<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A queued report moved on (App\Support\ReportExports::update): sent at once over Reverb on its maker's private
 * channel, so the page follows its progress without asking the server again and again.
 */
class ReportProgressEvent implements ShouldBroadcastNow
{
    use Dispatchable;

    /** @param  array<string, mixed>  $export  ReportExportResource */
    public function __construct(public int $userId, public array $export) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('App.Models.User.'.$this->userId)];
    }

    public function broadcastAs(): string
    {
        return 'report.progress';
    }

    public function broadcastWith(): array
    {
        return ['export' => $this->export];
    }
}
