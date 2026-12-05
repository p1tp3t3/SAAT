<?php

namespace App\Http\Controllers\Modules\Shared\Report;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Settings/Index');
    }

    public function clearCache(): RedirectResponse
    {
        Artisan::call('cache:clear');
        Artisan::call('config:clear');

        return back()->with('success', 'Cache cleared successfully!');
    }

    /**
     * View system logs. Same as CampusTrack2: the "admin.settings.logs" view does not exist,
     * so this renders the "View [admin.settings.logs] not found." error page (Ignition when APP_DEBUG=true).
     */
    public function logs()
    {
        $logFile = storage_path('logs/laravel.log');
        $logs = [];

        if (file_exists($logFile)) {
            $content = file_get_contents($logFile);
            $logs = array_reverse(explode("\n", $content));
            $logs = array_filter($logs);
            $logs = array_slice($logs, 0, 100);
        }

        return view('admin.settings.logs', compact('logs'));
    }
}
