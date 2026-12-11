<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => session('status'),
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): Response
    {
        $request->authenticate();

        $request->session()->regenerate();

        // the sign-in page (an Inertia form) shows the "Signed in" message first, then opens where signedIn says
        return $this->create()->with('signedIn', self::signedIn($request));
    }

    /** After a sign-in: the message to show, and where to go next (the page asked for, or the dashboard). */
    public static function signedIn(Request $request): array
    {
        return [
            'message' => 'Signed in successfully. Welcome back, '.$request->user()->name.'!',
            'redirect' => $request->session()->pull('url.intended', route('dashboard', absolute: false)),
        ];
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
