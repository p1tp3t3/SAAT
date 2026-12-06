<?php

namespace App\Http\Requests\Auth;

use App\Http\Middleware\EnsureAccountIsActive;
use App\Support\ActivityLog;
use App\Support\Notifications;
use App\Support\UserSessions;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /** Failed sign-ins (per email and IP) before sign-in is locked for that account, and for how long. */
    public const MAX_ATTEMPTS = 5;

    public const LOCK_SECONDS = 300;

    /** Failed sign-ins from one IP (any email: guessing accounts) before that device is locked, and for how long. */
    public const MAX_IP_ATTEMPTS = 20;

    public const IP_LOCK_SECONDS = 900;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials. administrators: the administrators' sign-in page (only
     * administrators; it opens during maintenance only); otherwise the usual one, for everyone (closed during
     * maintenance by BlockDuringMaintenance).
     *
     * @throws ValidationException
     */
    public function authenticate(bool $administrators = false): void
    {
        $this->ensureIsNotRateLimited();

        $guard = Auth::guard('web');

        // the password first (a wrong one fires the Failed event, which the activity log records)
        if (! $guard->validate($this->only('email', 'password'))) {
            RateLimiter::hit($this->throttleKey(), self::LOCK_SECONDS);
            RateLimiter::hit($this->ipThrottleKey(), self::IP_LOCK_SECONDS);
            event(new Failed('web', $guard->getLastAttempted(), $this->only('email')));

            // the attempt that reaches the limit locks sign-in for a while: the one failure administrators are notified of
            if (RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
                $description = 'Sign-in locked for '.Str::limit((string) $this->string('email'), 120).' after '.self::MAX_ATTEMPTS.' failed attempts';
                ActivityLog::record($guard->getLastAttempted(), 'auth', 'login.locked', $description, null, ['email' => Str::limit(Str::lower((string) $this->string('email')), 120, '')]);
                Notifications::signInLocked($description);
            }

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        // then the account: a deactivated one is refused before it is signed in
        $user = $guard->getLastAttempted();

        // the administrators' page: only administrators (the usual page is for everyone, outside maintenance)
        $admin = $user->hasRole('Administrator');
        if ($administrators && ! $admin) {
            ActivityLog::record($user, 'auth', 'login.refused', 'Sign-in refused: not an administrator (administrators\' sign-in page)');

            throw ValidationException::withMessages(['email' => 'Only administrators can sign in here.']);
        }
        if (! $user->activate) {
            ActivityLog::record($user, 'auth', 'login.refused', 'Sign-in refused: the account is deactivated');

            throw ValidationException::withMessages([
                'email' => EnsureAccountIsActive::MESSAGE,
            ]);
        }

        // a participant is signed in on one device at a time: another device's session blocks this sign-in
        // (an administrator can sign that device out on the Sessions page)
        if (UserSessions::limitedToOneDevice($user) && UserSessions::hasActive($user, $this->session()->getId())) {
            ActivityLog::record($user, 'auth', 'login.blocked', 'Sign-in refused: the account is signed in on another device');

            throw ValidationException::withMessages([
                'email' => UserSessions::CONFLICT_MESSAGE,
            ]);
        }

        $guard->login($user, $this->boolean('remember'));

        // a correct sign-in clears the account's count (the device's count runs out on its own)
        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        // the account (5 wrong passwords: 5 minutes), or this device (20 wrong sign-ins with any email: 15 minutes)
        $key = match (true) {
            RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS) => $this->throttleKey(),
            RateLimiter::tooManyAttempts($this->ipThrottleKey(), self::MAX_IP_ATTEMPTS) => $this->ipThrottleKey(),
            default => null,
        };
        if ($key === null) {
            return;
        }

        event(new Lockout($this));

        $seconds = max(1, RateLimiter::availableIn($key));
        $wait = $seconds >= 60 ? ceil($seconds / 60).' minute'.(ceil($seconds / 60) == 1 ? '' : 's') : $seconds.' second'.($seconds === 1 ? '' : 's');
        $message = "Too many failed sign-in attempts. Please try again in {$wait}.";

        // the sign-in page (JSON) gets the wait in seconds too, to keep the button disabled until then
        if ($this->expectsJson()) {
            throw new HttpResponseException(response()->json([
                'message' => $message,
                'errors' => ['email' => [$message]],
                'retry_after' => $seconds,
            ], 429, ['Retry-After' => $seconds]));
        }

        throw ValidationException::withMessages(['email' => $message]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return self::accountKey((string) $this->string('email'), (string) $this->ip());
    }

    /** The device's key: every failed sign-in from this IP, whatever the email. */
    public function ipThrottleKey(): string
    {
        return self::ipKey((string) $this->ip());
    }

    /** The lock of an email from an IP (also used by the Security Monitor to unlock it). */
    public static function accountKey(string $email, string $ip): string
    {
        return Str::transliterate(Str::lower($email).'|'.$ip);
    }

    /** The lock of an IP, whatever the email (also used by the Security Monitor). */
    public static function ipKey(string $ip): string
    {
        return 'login-ip|'.$ip;
    }
}
