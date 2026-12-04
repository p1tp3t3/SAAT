<?php

namespace App\Http\Resources\Modules\Admin;

use App\Http\Resources\Resource;
use App\Models\ActivityLog;
use App\Support\ActivityLog as Log;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * One entry of the activity log: when, who (and their role), what, the server's answer, and from where.
 * Load user.roles beforehand.
 *
 * @mixin ActivityLog
 */
class ActivityLogResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'when' => Present::date($this->created_at, 'M d, Y g:i:s A'),
            'when_iso' => $this->created_at?->toIso8601String(),
            'user' => $this->user ? [
                'name' => $this->user->name,
                'email' => $this->user->email,
                'role' => $this->user->roles->first()?->display_name,
            ] : null,
            'category' => $this->category,
            'category_label' => Log::CATEGORIES[$this->category] ?? ucfirst($this->category),
            'action' => $this->action,
            'description' => $this->description,
            'result' => $this->properties['result'] ?? null,
            'ip_address' => $this->ip_address,
            'device' => $this->user_agent,
        ];
    }
}
