<?php

namespace App\Http\Middleware;

use App\Http\Resources\Auth\AuthUserResource;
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
            'notifications' => fn () => Notifications::forUser($user),
            'notificationsUnread' => fn () => Notifications::unreadCount($user),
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
}
