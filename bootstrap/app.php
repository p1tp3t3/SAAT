<?php

use App\Http\Middleware\BlockDuringMaintenance;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureAccountIsSetUp;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogUserActivity;
use App\Http\Middleware\RememberReportFilter;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // a web server on this machine in front (production on HTTPS): trust what it says about the visitor
        // (their IP, for the sign-in limits and the logs, and that the page is https)
        // $middleware->trustProxies(at: ['127.0.0.1', '::1']);

        // the kiosk is let in by its signed link, not a session: what it kept while offline can be sent after its session ended
        $middleware->validateCsrfTokens(except: ['kiosk/*']);

        $middleware->web(append: [
            // a deactivated account is signed out
            EnsureAccountIsActive::class,
            // a new account's first sign-in: its profile and its own password first (the account setup page)
            EnsureAccountIsSetUp::class,
            // maintenance mode: everyone but the administrators goes to the maintenance page
            BlockDuringMaintenance::class,
            // every change people make goes in the activity log
            LogUserActivity::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            // every POST / PUT / PATCH / DELETE: 60 a minute per user (App\Support\RateLimits)
            'throttle:submits',
        ]);

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            // the report pages' shared filter, remembered between them
            'report.filter' => RememberReportFilter::class,
            'maintenance' => BlockDuringMaintenance::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
