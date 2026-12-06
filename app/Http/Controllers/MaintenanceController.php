<?php

namespace App\Http\Controllers;

use App\Support\Maintenance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The maintenance page: why the system is down and until when. It follows maintenance mode live (Reverb): when it
 * ends, the page goes back. Not under maintenance (or an administrator): straight back.
 */
class MaintenanceController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        if (! Maintenance::active() || $request->user()?->hasRole('Administrator')) {
            return redirect()->to($request->user() ? route('dashboard') : route('home'));
        }

        return Inertia::render('Maintenance/Index');
    }

    /** The state (App\Support\Maintenance::props), for the pages' re-check. */
    public function status(): JsonResponse
    {
        return response()->json(Maintenance::props());
    }
}
