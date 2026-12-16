<?php

namespace App\Http\Middleware;

use App\Support\ActivityLog;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logs every change a signed-in user makes (POST / PUT / PATCH / DELETE that went through) in the activity log
 * (App\Support\ActivityLog). Refused, invalid or failed requests, and check-in "preflights", are not logged.
 */
class LogUserActivity
{
    /**
     * Sign-in / sign-out are not changes by the user (they are logged by their own events, as Sign-in); nor is what a student
     * sends at the kiosk, which may be open in an organizer's browser.
     */
    private const SKIPPED = ['login', 'login.store', 'logout', 'kiosk.submit', 'kiosk.start', 'kiosk.location'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($this->shouldLog($request, $response)) {
            ActivityLog::recordRequest($request, $this->outcome($request, $response));
        }

        return $response;
    }

    private function shouldLog(Request $request, Response $response): bool
    {
        if ($request->isMethodSafe() || ! $request->user() || $response->getStatusCode() >= 400) {
            return false;
        }
        // (broadcasting/*: the browser connecting to the live updates on every page, not something the user did)
        if (in_array($request->route()?->getName(), self::SKIPPED, true) || $request->boolean('preflight') || $request->is('broadcasting/*')) {
            return false;
        }

        // a form that came back with errors (validation, or a refused delete) did not change anything
        $session = $request->hasSession() ? $request->session() : null;

        return ! ($session?->has('errors') || $session?->has('error'));
    }

    /** The server's own answer (e.g. "Activity archived: it has 3 attendance records..."). */
    private function outcome(Request $request, Response $response): ?string
    {
        if ($response instanceof JsonResponse) {
            $message = $response->getData(true)['message'] ?? null;

            return is_string($message) ? $message : null;
        }

        $flash = $request->hasSession() ? $request->session()->get('success') : null;

        return is_string($flash) ? $flash : null;
    }
}
