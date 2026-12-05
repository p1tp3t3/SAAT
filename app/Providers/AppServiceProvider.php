<?php

namespace App\Providers;

use App\Models\Activity;
use App\Models\User;
use App\Support\ActivityLog;
use App\Support\RateLimits;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // request limits (throttle:submits, attendance-scan, imports, exports, live-feeds)
        RateLimits::register();

        // the activity log: sign-ins, sign-outs and failed sign-ins (changes are logged by LogUserActivity)
        Event::listen(Login::class, fn (Login $event) => ActivityLog::record($event->user, 'auth', 'login', 'Signed in'));
        Event::listen(Logout::class, fn (Logout $event) => $event->user && ActivityLog::record($event->user, 'auth', 'logout', 'Signed out'));
        Event::listen(Failed::class, fn (Failed $event) => ActivityLog::record(
            $event->user,
            'auth',
            'login.failed',
            'Failed sign-in for '.Str::limit((string) ($event->credentials['email'] ?? 'an unknown account'), 120),
        ));

        Gate::define('viewAdmin', fn (User $user) => $user->hasRole('Administrator'));

        // activities (and their attendance): administrators, activity organizers, and program heads (for their programs)
        Gate::define('viewOrganizerAccess', fn (User $user) => $user->hasRole(['Administrator', 'Activity Organizer', 'Program Head']));

        // participants, analytics and reports: activity organizers only (administrators run the system:
        // users, programs, security, maintenance and logs)
        Gate::define('viewActivityOrganizer', fn (User $user) => $user->hasRole('Activity Organizer'));

        // Program Heads only read the attendance of their own program.
        Gate::define('viewProgramHead', fn (User $user) => $user->hasRole('Program Head'));

        Gate::define('manageActivity', function (User $user, ?Activity $activity = null) {
            if ($user->hasRole('Administrator')) {
                return true;
            }

            if (! $user->organizesActivities()) {
                return false;
            }

            return $activity === null || (int) $activity->organizer_id === (int) $user->id;
        });
    }
}
