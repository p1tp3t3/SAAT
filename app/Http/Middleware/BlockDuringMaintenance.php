<?php

namespace App\Http\Middleware;

use App\Support\Maintenance;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * While maintenance mode runs (App\Support\Maintenance), everyone but the administrators is sent to the maintenance
 * page: pages are redirected (an Inertia visit with a full page load), other requests get 503 with the reason.
 * Still open to everyone: the maintenance page (and its state), the administrators' sign-in page, signing out, and the broadcasting
 * auth (so the open pages keep hearing when it ends).
 */
class BlockDuringMaintenance
{
    /** Routes that stay open while it runs. */
    public const OPEN = ['maintenance', 'maintenance.status', 'admin.login', 'admin.login.store', 'logout'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! Maintenance::active() || $request->user()?->hasRole('Administrator') || $this->open($request)) {
            return $next($request);
        }

        if ($request->header('X-Inertia')) {
            return Inertia::location(route('maintenance'));
        }

        if ($request->expectsJson() || ! $request->isMethod('GET')) {
            $maintenance = Maintenance::props();

            return response()->json([
                'message' => 'The system is under maintenance'.($maintenance['reason'] ? ': '.$maintenance['reason'] : '.'),
                'maintenance' => $maintenance,
            ], 503);
        }

        return redirect()->route('maintenance');
    }

    private function open(Request $request): bool
    {
        return in_array($request->route()?->getName(), self::OPEN, true) || $request->is('broadcasting/*', 'up');
    }
}
