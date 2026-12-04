<?php

namespace App\Http\Middleware;

use App\Http\Resources\Auth\AuthUserResource;
use App\Support\AppSettings;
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
            // the Settings page's defaults the forms show (e.g. the maximum participants placeholder)
            'defaults' => fn () => $user ? ['max_participants' => AppSettings::maxParticipantsDefault()] : null,
            // The header bell (App\Support\Notifications), newest first.
            'notifications' => fn () => Notifications::forUser($user),
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                // a refused sign-in (signed in on another device): lets the participant ask for a revoke
                'session_conflict' => $request->session()->get('session_conflict'),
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
