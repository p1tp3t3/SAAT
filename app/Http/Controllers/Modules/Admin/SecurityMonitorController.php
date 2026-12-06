<?php

namespace App\Http\Controllers\Modules\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Services\SecurityMonitorService;
use App\Support\IpBlocklist;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * System > Security Monitor (administrators): sign-in attacks and locks right now, the security checks and the live
 * feed (the page reloads its data every few seconds), and unlocking a locked email or IP address.
 */
class SecurityMonitorController extends Controller
{
    public function __construct(private SecurityMonitorService $monitor) {}

    public function index(): Response
    {
        return Inertia::render('Admin/Security/Monitor', $this->monitor->snapshot());
    }

    /** One security log in full (View details): JSON. */
    public function show(ActivityLog $log): JsonResponse
    {
        abort_unless(in_array($log->category, SecurityMonitorService::LOG_CATEGORIES, true), 404);

        return response()->json(['log' => $this->monitor->details($log)]);
    }

    /** Unlocks sign-in: an email from an IP ({ type: account, email, ip }), or an IP ({ type: ip, ip }). */
    public function unlock(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:account,ip'],
            'ip' => ['required', 'ip'],
            'email' => ['required_if:type,account', 'nullable', 'string', 'max:255'],
        ]);

        $wasLocked = $this->monitor->unlock($data['type'], $data['ip'], $data['email'] ?? null);
        $what = $data['type'] === 'ip' ? "the IP address {$data['ip']}" : "{$data['email']} from {$data['ip']}";

        return $this->done(back(), $wasLocked ? "Sign-in unlocked for {$what}." : "Sign-in was not locked for {$what}; its failed attempts were reset.");
    }

    /** Blocks an IP address (from its log): { ip, duration (minutes, or forever) }. Your own address cannot be blocked. */
    public function block(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'ip' => ['required', 'ip', Rule::notIn([$request->ip()])],
            'duration' => ['required', Rule::in(array_keys(IpBlocklist::DURATIONS))],
        ], ['ip.not_in' => 'This is the address you are using now: blocking it would lock you out.']);

        $minutes = $data['duration'] === 'forever' ? null : (int) $data['duration'];
        IpBlocklist::block($data['ip'], $minutes, $request->user());

        return $this->done(back(), "The IP address {$data['ip']} is blocked ".($minutes ? 'for '.IpBlocklist::DURATIONS[$data['duration']] : 'until it is unblocked').'.');
    }

    public function unblock(Request $request): RedirectResponse|JsonResponse
    {
        $ip = $request->validate(['ip' => ['required', 'ip']])['ip'];

        return IpBlocklist::unblock($ip, $request->user())
            ? $this->done(back(), "The IP address {$ip} is unblocked.")
            : $this->failed("The IP address {$ip} is not blocked.", 404);
    }
}
