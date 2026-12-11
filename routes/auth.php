<?php

use App\Http\Controllers\Auth\AccountSetupController;
use App\Http\Controllers\Auth\AdminLoginController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    // No self-registration: accounts are created by administrators (Users > Add / Import).
    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    // at most 10 sign-in requests a minute per IP; LoginRequest also locks an account after 5 wrong passwords
    // (5 minutes) and a device after 20 wrong sign-ins with any email (15 minutes)
    Route::post('login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');

    // the administrators' sign-in page: the key in the address is checked against ADMIN_LOGIN_PASSWORD (hashed);
    // open during maintenance (App\Http\Middleware\BlockDuringMaintenance)
    Route::prefix('admin/login/{password}')->name('admin.')->group(function () {
        Route::get('/', [AdminLoginController::class, 'create'])->name('login');
        Route::post('/', [AdminLoginController::class, 'store'])->middleware('throttle:login')->name('login.store');
    });

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->name('password.store');
});

Route::middleware('auth')->group(function () {
    // the first sign-in: check the profile and choose a password of their own (EnsureAccountIsSetUp)
    Route::get('account/setup', [AccountSetupController::class, 'show'])->name('account.setup');
    Route::put('account/setup', [AccountSetupController::class, 'update'])->name('account.setup.update');

    Route::get('verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
