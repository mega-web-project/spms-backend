<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Checks an email and password without starting a session.
 *
 * Login and supervisor approval share this, and share one attempt limit, so
 * neither can be used to guess passwords around the other.
 */
class CredentialCheck
{
    private const MAX_FAILURES = 5;

    private const LOCKOUT_SECONDS = 60;

    /**
     * Returns the matching user, or null if the details are wrong.
     * Aborts with 429 after too many failures. Does not check account status.
     */
    public static function user(string $email, string $password, ?string $ip): ?User
    {
        $key = 'login-attempts:'.Str::lower($email).'|'.$ip;

        if (RateLimiter::tooManyAttempts($key, self::MAX_FAILURES)) {
            abort(429, 'Too many failed attempts. Try again in '.RateLimiter::availableIn($key).' seconds.');
        }

        $guard = Auth::guard('web');

        if (! $guard->validate(['email' => $email, 'password' => $password])) {
            RateLimiter::hit($key, self::LOCKOUT_SECONDS);

            return null;
        }

        RateLimiter::clear($key);

        return $guard->getLastAttempted();
    }
}
