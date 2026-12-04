<?php

namespace App\Http\Requests\Concerns;

use App\Support\RateLimits;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\RateLimiter;

/**
 * A request's own rate limit, like LoginRequest's: each request class sets how many times it may be sent and in
 * how long, with rateLimit(): [max attempts, window in seconds] (null: no limit for this one, e.g. a page view).
 * Every attempt counts (per user, or per IP when signed out), before validation; over the limit the request is
 * refused with how long to wait (RateLimits::tooMany: JSON 429, or back to the page with the message).
 *
 *   class ScanAttendanceRequest extends FormRequest
 *   {
 *       use ThrottlesRequest;
 *
 *       protected function rateLimit(): ?array { return [10, 60]; } // 10 a minute
 *   }
 */
trait ThrottlesRequest
{
    /** [max attempts, window in seconds], or null for no limit. */
    abstract protected function rateLimit(): ?array;

    public function validateResolved(): void
    {
        $this->ensureIsNotRateLimited();

        parent::validateResolved();
    }

    protected function ensureIsNotRateLimited(): void
    {
        $limit = $this->rateLimit();
        if ($limit === null) {
            return;
        }

        [$maxAttempts, $decaySeconds] = $limit;
        $key = $this->rateLimitKey();

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($key);

            throw new HttpResponseException(RateLimits::tooMany($this, ['Retry-After' => $seconds], $seconds));
        }

        RateLimiter::hit($key, $decaySeconds);
    }

    /** One count per request class and user (or IP address when signed out). */
    protected function rateLimitKey(): string
    {
        return 'request:'.static::class.':'.($this->user()?->id ? 'user:'.$this->user()->id : 'ip:'.$this->ip());
    }
}
