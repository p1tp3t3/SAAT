<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Support\AdminLogin;
use App\Support\Maintenance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The administrators' sign-in page: /admin/login/{password}, where the password is the key whose hash is
 * ADMIN_LOGIN_PASSWORD in .env (App\Support\AdminLogin). It opens only while maintenance mode is running (when the
 * usual sign-in page is closed); otherwise, or with a wrong key, it is a 404, as if the page did not exist, and
 * administrators sign in on the usual page. Only administrators sign in here.
 */
class AdminLoginController extends Controller
{
    public function create(string $password): Response
    {
        $this->ensureOpen($password);

        return Inertia::render('Auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => session('status'),
            'adminKey' => $password,
        ]);
    }

    public function store(LoginRequest $request, string $password): RedirectResponse|JsonResponse
    {
        $this->ensureOpen($password);

        $request->authenticate(administrators: true);
        $request->session()->regenerate();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Signed in successfully. Welcome back, '.$request->user()->name.'!',
                'redirect' => $request->session()->pull('url.intended', route('dashboard')),
            ]);
        }

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /** Open only during maintenance, and with the right key: otherwise a 404. */
    private function ensureOpen(string $password): void
    {
        abort_unless(Maintenance::active() && AdminLogin::check($password), 404);
    }
}
