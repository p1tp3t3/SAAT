<?php

namespace App\Http\Controllers\Modules\Shared\Report;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Shared\Report\UpdateSettingsRequest;
use App\Support\AppSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Settings/Index', [
            'settings' => [
                'app_name' => config('app.name'),
                'max_participants_default' => AppSettings::maxParticipantsDefault(),
                'email_notifications' => (bool) Cache::get('email_notifications', true),
            ],
        ]);
    }

    public function update(UpdateSettingsRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        foreach ($validated as $key => $value) {
            Cache::put($key, $value, now()->addDays(365));
        }

        return back()->with('success', 'Settings updated successfully!');
    }

    public function clearCache(): RedirectResponse
    {
        // Keep the saved settings: they live in the cache store.
        $saved = collect(['max_participants_default', 'email_notifications'])
            ->filter(fn ($key) => Cache::has($key))
            ->mapWithKeys(fn ($key) => [$key => Cache::get($key)]);

        Artisan::call('cache:clear');
        Artisan::call('config:clear');

        foreach ($saved as $key => $value) {
            Cache::put($key, $value, now()->addDays(365));
        }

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
