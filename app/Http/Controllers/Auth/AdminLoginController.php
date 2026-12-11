<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Support\AdminLogin;
use App\Support\Maintenance;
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

    public function store(LoginRequest $request, string $password): Response
    {
        $this->ensureOpen($password);

        $request->authenticate(administrators: true);
        $request->session()->regenerate();

        return $this->create($password)->with('signedIn', AuthenticatedSessionController::signedIn($request));
    }

    /** Open only during maintenance, and with the right key: otherwise a 404. */
    private function ensureOpen(string $password): void
    {
        abort_unless(Maintenance::active() && AdminLogin::check($password), 404);
    }
}
