<?php

namespace App\Http\Middleware;

use App\Http\Resources\Auth\AuthUserResource;
use App\Models\Semester;
use App\Support\DefaultLocation;
use App\Support\Maintenance;
use App\Support\Notifications;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Props shared with every page.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        if ($user) {
            $user->loadMissing('roles', 'program');
        }

        return [
            ...parent::share($request),
            'appName' => config('app.name', 'SAAT'),
            'auth' => [
                'user' => AuthUserResource::one($user),
            ],
            // The header bell (App\Support\Notifications), newest first.
            // the current school year and semester (during a break: the next one, with when it starts), in the top bar
            'currentTerm' => fn () => $user ? self::currentTerm() : null,
            'notifications' => fn () => Notifications::forUser($user),
            'notificationsUnread' => fn () => Notifications::unreadCount($user),
            // where the maps start and new activity days are placed (App\Support\DefaultLocation, set in Settings)
            'defaultLocation' => fn () => DefaultLocation::get(),
            // maintenance mode (App\Support\Maintenance): every page follows it (MaintenanceWatcher)
            'maintenance' => fn () => Maintenance::props(),
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'info' => $request->session()->get('info'),
                'status' => $request->session()->get('status'),
                'import_summary' => $request->session()->get('import_summary'),
                'import_errors' => $request->session()->get('import_errors'),
                'import_message' => $request->session()->get('import_message'),
                'import_error_report_url' => $request->session()->get('import_error_report_url'),
            ],
        ];
    }

    /** ['semester' => '1st Semester', 'school_year' => 'SY 2026-2027', 'starts' => null | 'Jan 05, 2027'], or null. */
    private static function currentTerm(): ?array
    {
        $semester = Semester::current();

        return $semester ? [
            'semester' => $semester->termLabel(),
            'school_year' => 'SY '.$semester->schoolYear?->name,
            'starts' => $semester->start_date->isFuture() ? $semester->start_date->format('M d, Y') : null,
        ] : null;
    }
}
