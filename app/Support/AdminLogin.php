<?php

namespace App\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Throwable;

/**
 * The administrators' sign-in page (/admin/login/{password}): its key is kept hashed in .env (ADMIN_LOGIN_PASSWORD,
 * config app.admin_login_password; php artisan admin:login-password makes one). It opens only while
 * maintenance mode is running, when the usual sign-in page is closed; the rest of the time administrators sign in on
 * the usual sign-in page.
 */
class AdminLogin
{
    /** A key is set: ADMIN_LOGIN_PASSWORD holds a password hash (anything else is ignored, so no one is locked out). */
    public static function configured(): bool
    {
        $hash = (string) config('app.admin_login_password');

        return $hash !== '' && password_get_info($hash)['algoName'] !== 'unknown';
    }

    /** A key can go in the address: 8 to 128 letters, numbers, - or _. */
    public const KEY_PATTERN = '/^[A-Za-z0-9_-]{8,128}$/';

    /**
     * Sets the key: its hash goes in .env (ADMIN_LOGIN_PASSWORD, replaced or added) and takes effect at once (the config
     * cache is cleared).
     */
    public static function setPassword(string $password): void
    {
        $hash = Hash::make($password);
        $path = app()->environmentFilePath();
        $line = "ADMIN_LOGIN_PASSWORD='{$hash}'";
        $env = File::exists($path) ? File::get($path) : '';
        $env = preg_match('/^ADMIN_LOGIN_PASSWORD=.*$/m', $env)
            ? preg_replace_callback('/^ADMIN_LOGIN_PASSWORD=.*$/m', fn () => $line, $env)
            : rtrim($env).PHP_EOL.PHP_EOL."# the administrators' sign-in page: /admin/login/{password} (hashed; php artisan admin:login-password)".PHP_EOL.$line.PHP_EOL;
        File::put($path, $env);

        config(['app.admin_login_password' => $hash]);
        try {
            Artisan::call('config:clear');
        } catch (Throwable) {
            // nothing cached
        }
    }

    /** The key in the address matches the hash in .env. */
    public static function check(?string $password): bool
    {
        if (! self::configured() || blank($password)) {
            return false;
        }

        try {
            return Hash::check($password, (string) config('app.admin_login_password'));
        } catch (Throwable) {
            // not a hash this app can read
            return false;
        }
    }
}
