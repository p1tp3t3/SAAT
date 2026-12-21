<?php

namespace App\Http\Resources\Modules\Admin;

use App\Http\Resources\Resource;
use App\Models\User;
use App\Support\UserSessions;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * A participant's signed-in device on the Sessions page (a row of the sessions table) and whose it is. Never the
 * session id itself (it signs the device in): a short hash of it.
 */
class SessionResource extends Resource
{
    public function __construct(object $session, private User $user)
    {
        parent::__construct($session);
    }

    public function toArray(Request $request): array
    {
        $lastActive = Carbon::createFromTimestamp($this->resource->last_activity);
        // unused for the session lifetime, it ends (and the participant can sign in elsewhere)
        $expires = $lastActive->copy()->addMinutes((int) config('session.lifetime', 120))->timezone(config('app.timezone'));

        return [
            'id' => substr(hash('sha256', $this->resource->id), 0, 16),
            'user' => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'id_number' => $this->user->id_number,
                'email' => $this->user->email,
                'program' => $this->user->latestEnrollment?->program?->abbreviation,
            ],
            'device' => UserSessions::device($this->resource->user_agent),
            'ip_address' => $this->resource->ip_address,
            'last_active' => $lastActive->diffForHumans(),
            'expires_at' => $expires->format('M d, Y g:i A'),
            'expires_in' => $expires->diffForHumans(),
        ];
    }
}
