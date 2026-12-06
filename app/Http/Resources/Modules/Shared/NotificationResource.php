<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use App\Models\Notification;
use Illuminate\Http\Request;

/**
 * A notification of the header bell and the Notifications page: its type, title, body, the page it opens, when
 * and whether it was read.
 *
 * @mixin Notification
 */
class NotificationResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'title' => $this->title,
            'body' => $this->body ?? '',
            'href' => $this->href,
            'time' => $this->created_at->toIso8601String(),
            'time_display' => $this->created_at->diffForHumans(),
            'read' => $this->read_at !== null,
        ];
    }
}
