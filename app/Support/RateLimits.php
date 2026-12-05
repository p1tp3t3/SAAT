<?php

namespace App\Support;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * SAAT's request limits (per signed-in user, or per IP when signed out).
 *
 * Each form request sets its own limit and window (App\Http\Requests\Concerns\ThrottlesRequest), e.g. the
 * check-in 10 a minute, a user import 5 in 10 minutes. These route limits (`throttle:<name>`) cover the rest:
 *
 *   submits      60 / min   every POST / PUT / PATCH / DELETE (the web group): a backstop, also for the routes
 *                           without a request class (status buttons, deletes); page views are not counted
 *   live-feeds  120 / min   the live attendance and activity-log feeds (they refresh every few seconds)
 *   login        10 / min   sign-in requests per IP, right or wrong (LoginRequest also locks after failed ones)
 *
 * Over a limit, an API call (JSON) gets a 429 with the wait in its message; a form goes back with that message.
 */
class RateLimits
{
    public const LIMITS = [
        'submits' => 60,
        'live-feeds' => 120,
        'login' => 10,
    ];

    public static function register(): void
    {
        foreach (self::LIMITS as $name => $perMinute) {
            RateLimiter::for($name, function (Request $request) use ($name, $perMinute) {
                // the general limit only counts requests that change something
                if ($name === 'submits' && $request->isMethodSafe()) {
                    return Limit::none();
                }

                return Limit::perMinute($perMinute)
                    ->by($request->user()?->id ? 'user:'.$request->user()->id : 'ip:'.$request->ip())
                    ->response(fn (Request $request, array $headers) => self::tooMany($request, $headers));
            });
        }
    }

    /** The answer when a limit is reached: how long to wait, as JSON or as an error notice on the page. */
    public static function tooMany(Request $request, array $headers, ?int $seconds = null): Response
    {
        $seconds = max(1, $seconds ?? (int) ($headers['Retry-After'] ?? 60));
        $message = 'Too many requests. Please wait '.self::duration($seconds).' and try again.';

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'retry_after' => $seconds], 429, $headers);
        }

        return back()->with('error', $message)->withHeaders($headers);
    }

    /** "45 seconds", "1 minute", "9 minutes". */
    private static function duration(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds.' '.($seconds === 1 ? 'second' : 'seconds');
        }
        $minutes = (int) ceil($seconds / 60);

        return $minutes.' '.($minutes === 1 ? 'minute' : 'minutes');
    }
}
