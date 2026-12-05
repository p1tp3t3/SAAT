<?php

namespace App\Http\Controllers\Modules\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Admin\RevokeUserSessionsRequest;
use App\Models\User;
use App\Support\UserSessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Session management (administrators): the participants' signed-in devices (one at a time), and signing a
 * participant out (so they can sign in on another device).
 */
class SessionController extends Controller
{
    public function index(): Response
    {
        $sessions = UserSessions::active()->orderByDesc('last_activity')->get();
        $users = User::with('roles', 'userProgram.program')->whereIn('id', $sessions->pluck('user_id')->unique())->get()->keyBy('id');

        $rows = $sessions
            ->filter(fn ($session) => ($user = $users->get($session->user_id)) && UserSessions::limitedToOneDevice($user))
            ->map(function ($session) use ($users) {
                $user = $users->get($session->user_id);

                return [
                    // never the session id itself (it signs the device in)
                    'id' => substr(hash('sha256', $session->id), 0, 16),
                    'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'program' => $user->userProgram?->program?->abbreviation],
                    'device' => UserSessions::device($session->user_agent),
                    'ip_address' => $session->ip_address,
                    'last_active' => Carbon::createFromTimestamp($session->last_activity)->diffForHumans(),
                    // unused for the session lifetime, it ends (and the participant can sign in elsewhere)
                    'expires_at' => ($expires = Carbon::createFromTimestamp($session->last_activity)->addMinutes((int) config('session.lifetime', 120))->timezone(config('app.timezone')))->format('M d, Y g:i A'),
                    'expires_in' => $expires->diffForHumans(),
                ];
            })
            ->values();

        return Inertia::render('Admin/Sessions/Index', [
            'sessions' => $rows,
        ]);
    }

    /** Signs the participant out of every device. */
    public function destroy(RevokeUserSessionsRequest $request, User $user): RedirectResponse|JsonResponse
    {
        UserSessions::revoke($user);

        return $this->done(back(), "{$user->name} was signed out. They can now sign in on their new device.");
    }
}
