<?php

namespace App\Http\Controllers\Modules\Shared\Report;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Admin\AdminLoginKeyRequest;
use App\Http\Requests\Modules\Admin\DefaultLocationRequest;
use App\Http\Requests\Modules\Admin\MailSettingsRequest;
use App\Http\Requests\Modules\Admin\MaintenanceRequest;
use App\Support\AdminLogin;
use App\Support\DefaultLocation;
use App\Support\MailSettings;
use App\Support\Maintenance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class SettingsController extends Controller
{
    public function index(): Response
    {
        $state = Maintenance::state();

        return Inertia::render('Admin/Settings/Index', [
            // the form starts from the saved values (in the app's time zone, for the date-time inputs)
            'maintenanceForm' => [
                'enabled' => Maintenance::props()['enabled'],
                'starts_at' => $state['starts_at'] ? Carbon::parse($state['starts_at'])->setTimezone(config('app.timezone'))->format('Y-m-d\TH:i') : null,
                'ends_at' => $state['ends_at'] ? Carbon::parse($state['ends_at'])->setTimezone(config('app.timezone'))->format('Y-m-d\TH:i') : null,
                'reason' => $state['reason'],
            ],
            // email (SMTP): the saved settings, else .env's (never the password)
            'mailForm' => MailSettings::form(),
            // the administrators' sign-in page: whether it has a key (the key itself is only hashed)
            'adminLogin' => ['configured' => AdminLogin::configured()],
        ]);
    }

    /** The default location: where the maps start and new activity days are placed (the days saved before keep theirs). */
    public function location(DefaultLocationRequest $request): RedirectResponse|JsonResponse
    {
        DefaultLocation::save($request->validated(), $request->user());

        return $this->done(back(), 'Default location saved.', ['defaultLocation' => DefaultLocation::get()]);
    }

    /** Email (SMTP): saved, and used at once for every email the system sends. */
    public function mail(MailSettingsRequest $request): RedirectResponse|JsonResponse
    {
        MailSettings::save($request->validated(), $request->user());

        return $this->done(back(), 'Email settings saved.', ['mailForm' => MailSettings::form()]);
    }

    /** A test email with the saved settings, to the address given. */
    public function testMail(Request $request): RedirectResponse|JsonResponse
    {
        $to = $request->validate(['to' => ['required', 'email', 'max:255']])['to'];

        try {
            Mail::raw('This is a test email from '.config('app.name').'. The email (SMTP) settings work.', fn ($message) => $message->to($to)->subject(config('app.name').': test email'));
        } catch (Throwable $exception) {
            return $this->failed('The test email could not be sent: '.Str::limit($exception->getMessage(), 300));
        }

        return $this->done(back(), "Test email sent to {$to}.");
    }

    /** The administrators' sign-in page: a new key (the current one first, when there is one). */
    public function adminLogin(AdminLoginKeyRequest $request): RedirectResponse|JsonResponse
    {
        AdminLogin::setPassword($request->validated('password'));

        return $this->done(back(), 'The administrators\' sign-in page is now '.route('admin.login', $request->validated('password')).'. Keep this address safe.');
    }

    /** Maintenance mode on (now, or from a set time; until a set time, or until turned off; with a reason) or off. */
    public function maintenance(MaintenanceRequest $request): RedirectResponse|JsonResponse
    {
        if (! $request->boolean('enabled')) {
            Maintenance::disable($request->user());

            return $this->done(back(), 'Maintenance mode is off.', ['maintenance' => Maintenance::props()]);
        }

        $startsAt = $request->date('starts_at');
        Maintenance::enable($startsAt && $startsAt->isFuture() ? $startsAt : null, $request->date('ends_at'), trim(strip_tags((string) $request->input('reason'))) !== '' ? (string) $request->string('reason')->trim() : null, $request->user());

        return $this->done(back(), Maintenance::active()
            ? 'Maintenance mode is on: everyone but the administrators is on the maintenance page.'
            : 'Maintenance is scheduled: the users were notified.', ['maintenance' => Maintenance::props()]);
    }

    /** php artisan optimize:clear: the cached config, routes, views and events, the compiled files and the app's cache. */
    public function clearCache(): RedirectResponse|JsonResponse
    {
        Artisan::call('optimize:clear');

        return $this->done(back(), 'Optimization cleared: the cached config, routes, views, events and data were removed.');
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
