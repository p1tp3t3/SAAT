<?php

namespace App\Http\Requests\Auth;

use App\Http\Middleware\EnsureAccountIsActive;
use App\Support\ActivityLog;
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
    /** Failed sign-ins (per email and IP) before sign-in is locked for a while. */
    public const MAX_ATTEMPTS = 5;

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
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $guard = Auth::guard('web');

        // the password first (a wrong one fires the Failed event, which the activity log records)
        if (! $guard->validate($this->only('email', 'password'))) {
            RateLimiter::hit($this->throttleKey());
            event(new Failed('web', $guard->getLastAttempted(), $this->only('email')));

            // the attempt that reaches the limit locks sign-in for a while: the one failure administrators are notified of
            if (RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
                ActivityLog::record(
                    $guard->getLastAttempted(),
                    'auth',
                    'login.locked',
                    'Sign-in locked for '.Str::limit((string) $this->string('email'), 120).' after '.self::MAX_ATTEMPTS.' failed attempts',
                );
            }

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        // then the account: a deactivated one is refused before it is signed in
        $user = $guard->getLastAttempted();
        if (! $user->is_active) {
            ActivityLog::record($user, 'auth', 'login.refused', 'Sign-in refused: the account is deactivated');

            throw ValidationException::withMessages([
                'email' => EnsureAccountIsActive::MESSAGE,
            ]);
        }

        // a participant is signed in on one device at a time: another device's session blocks this sign-in,
        // and the page offers to ask an administrator to sign that device out (with a short-lived token)
        if (UserSessions::limitedToOneDevice($user) && UserSessions::hasActive($user, $this->session()->getId())) {
            ActivityLog::record($user, 'auth', 'login.blocked', 'Sign-in refused: the account is signed in on another device');
            $token = UserSessions::requestToken($user);

            // the sign-in page calls this as JSON: the token comes with the errors
            if ($this->expectsJson()) {
                throw new HttpResponseException(response()->json([
                    'message' => UserSessions::CONFLICT_MESSAGE,
                    'errors' => ['email' => [UserSessions::CONFLICT_MESSAGE]],
                    'session_conflict' => $token,
                ], 422));
            }

            $this->session()->flash('session_conflict', $token);

            throw ValidationException::withMessages([
                'email' => UserSessions::CONFLICT_MESSAGE,
            ]);
        }

        $guard->login($user, $this->boolean('remember'));

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
