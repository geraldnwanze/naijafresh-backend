<?php

namespace App\Services\Auth;

use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Exceptions\ThrottleRequestsException;

/**
 * Slows down password guessing against one account.
 *
 * Failed sign-ins are counted per account (the email), not per address: the
 * address the app sees comes from a header a visitor can set to anything, so a
 * limit that depended on it could be reset by changing the header. The cost is
 * that someone can briefly stop an account's owner signing in by failing on
 * purpose; the window is a minute, and a successful sign-in clears the count.
 */
class LoginAttempts
{
    private const WINDOW_SECONDS = 60;

    public function __construct(private readonly RateLimiter $limiter) {}

    /**
     * @throws ThrottleRequestsException when the account has had too many recent failures
     */
    public function ensureNotLockedOut(string $email): void
    {
        $key = $this->key($email);

        if ($this->limiter->tooManyAttempts($key, $this->maxFailures())) {
            $retryAfter = $this->limiter->availableIn($key);

            throw new ThrottleRequestsException(
                'Too many sign-in attempts. Please try again in a minute.',
                headers: ['Retry-After' => $retryAfter, 'X-RateLimit-Reset' => time() + $retryAfter],
            );
        }
    }

    public function recordFailure(string $email): void
    {
        $this->limiter->hit($this->key($email), self::WINDOW_SECONDS);
    }

    public function clear(string $email): void
    {
        $this->limiter->clear($this->key($email));
    }

    private function key(string $email): string
    {
        return 'login-failures:'.mb_strtolower(trim($email));
    }

    private function maxFailures(): int
    {
        return max(1, (int) config('naijafresh.auth.login_per_account'));
    }
}
