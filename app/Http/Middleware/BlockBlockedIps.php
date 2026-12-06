<?php

namespace App\Http\Middleware;

use App\Support\ActivityLog;
use App\Support\IpBlocklist;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses every request from an IP address an administrator blocked (IpBlocklist, System > Security Monitor):
 * a 403 page (JSON for API calls). The first refused request in each 10 minutes goes in the activity log.
 */
class BlockBlockedIps
{
    public function handle(Request $request, Closure $next): Response
    {
        $ip = $request->ip();
        if (! IpBlocklist::isBlocked($ip)) {
            return $next($request);
        }

        if (Cache::add('blocked-ip-logged:'.$ip, true, now()->addMinutes(10))) {
            ActivityLog::record(null, 'security', 'security.blocked-request', "Refused a request from the blocked IP address {$ip}", null, ['path' => '/'.ltrim($request->path(), '/')], $request);
        }

        $message = 'Access from your network has been blocked. Contact the system administrator if you think this is a mistake.';

        return $request->expectsJson()
            ? response()->json(['message' => $message], 403)
            : response()->view('errors.blocked', ['message' => $message], 403);
    }
}
