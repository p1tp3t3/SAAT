<?php

namespace App\Http\Controllers\Modules\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Admin\RevokeUserSessionsRequest;
use App\Http\Resources\Modules\Admin\SessionResource;
use App\Models\User;
use App\Support\ActivityLog;
use App\Support\UserSessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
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
        $users = User::with('roles', 'latestEnrollment.program')->whereIn('id', $sessions->pluck('user_id')->unique())->get()->keyBy('id');

        $rows = $sessions
            ->filter(fn ($session) => ($user = $users->get($session->user_id)) && UserSessions::limitedToOneDevice($user))
            ->map(fn ($session) => SessionResource::one($session, $users->get($session->user_id)))
            ->values();

        return Inertia::render('Admin/Sessions/Index', [
            'sessions' => $rows,
        ]);
    }

    /**
     * Signs the participant out of every device. The ended sessions are gone from the sessions table afterwards:
     * their device, IP address and user agent are kept in the log entry of the sign-out (ActivityLog::details).
     */
    public function destroy(RevokeUserSessionsRequest $request, User $user): RedirectResponse|JsonResponse
    {
        $ended = UserSessions::revoke($user);
        ActivityLog::details(['devices' => $ended]);

        $from = $ended ? ' of '.UserSessions::describe($ended) : '';

        return $this->done(back(), "{$user->name} was signed out{$from}. They can now sign in on their new device.");
    }
}
