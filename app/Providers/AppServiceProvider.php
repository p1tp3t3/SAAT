<?php

namespace App\Providers;

use App\Models\ActivitySchedule;
use App\Models\User;
use App\Support\ActivityLog;
use App\Support\MailSettings;
use App\Support\RateLimits;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // which semester each date belongs to, worked out once per request (Semester::idOn)
        $this->app->scoped('semester.periods', fn () => new \ArrayObject);
    }

    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // production on HTTPS (APP_URL https://...): every link, redirect and asset is https, even behind a web
        // server that passes requests on as http
        if ($this->app->isProduction() && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // the email (SMTP) settings saved on Settings replace .env's MAIL_* values
        MailSettings::apply();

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
            null,
            ['email' => Str::limit(Str::lower((string) ($event->credentials['email'] ?? '')), 120, '')],
        ));

        Gate::define('viewAdmin', fn (User $user) => $user->hasRole('Administrator'));

        // the programs (list and view): administrators manage them, activity organizers only view them
        Gate::define('viewPrograms', fn (User $user) => $user->hasRole(['Administrator', 'Activity Organizer']));

        // the staff's pages (Kiosk Management, the attendance requests): administrators, activity organizers and program heads
        Gate::define('viewOrganizerAccess', fn (User $user) => $user->hasRole(['Administrator', 'Activity Organizer', 'Program Head']));

        // the activities (and their attendance): activity organizers and program heads, not administrators (system administrators)
        Gate::define('viewActivities', fn (User $user) => $user->hasRole(['Activity Organizer', 'Program Head']));

        // the student pages (/student/...): the Student role
        Gate::define('viewStudent', fn (User $user) => $user->hasRole('Student'));

        // students and analytics: activity organizers only (administrators run the system:
        // users, programs, security, maintenance and logs)
        Gate::define('viewActivityOrganizer', fn (User $user) => $user->hasRole('Activity Organizer'));

        // Program Heads only read the attendance of their own program.
        Gate::define('viewProgramHead', fn (User $user) => $user->hasRole('Program Head'));

        Gate::define('manageActivity', function (User $user, ?ActivitySchedule $activity = null) {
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
