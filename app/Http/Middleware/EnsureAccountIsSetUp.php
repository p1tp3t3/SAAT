<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A new account's first sign-in: until it has checked its profile and chosen its own password (users.
 * already_updated_profile / already_updated_password), every page goes to the account setup page.
 */
class EnsureAccountIsSetUp
{
    public const MESSAGE = 'Set up your account first: check your profile and choose your own password.';

    /** What such an account may still open: the setup page (its profile picture too), signing out, pictures and the maintenance page. */
    private const ALLOWED = ['account.setup', 'account.setup.*', 'profile.photo.*', 'logout', 'users.photo', 'maintenance', 'maintenance.*', 'verification.*'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->needsAccountSetup() || $request->routeIs(...self::ALLOWED)) {
            return $next($request);
        }

        return $request->expectsJson() && ! $request->header('X-Inertia')
            ? response()->json(['message' => self::MESSAGE, 'redirect' => route('account.setup')], 403)
            : redirect()->route('account.setup');
    }
}
