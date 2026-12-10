<?php

namespace App\Auth;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter as FortifyLoginRateLimiter;

/**
 * Spec 8: at most 5 failed login attempts per 15 minutes from one IP address, and at most
 * portal.security.login_account_max_attempts on one account from anywhere (guessing one
 * person's password from many addresses). Only failed attempts count (Fortify increments on
 * failure); a successful sign-in clears both.
 */
class LoginRateLimiter extends FortifyLoginRateLimiter
{
    public function tooManyAttempts(Request $request)
    {
        return $this->limiter->tooManyAttempts($this->throttleKey($request), config('portal.security.login_max_attempts'))
            || $this->limiter->tooManyAttempts($this->accountKey($request), config('portal.security.login_account_max_attempts'));
    }

    public function increment(Request $request)
    {
        $seconds = config('portal.security.login_decay_minutes') * 60;

        $this->limiter->hit($this->throttleKey($request), $seconds);
        $this->limiter->hit($this->accountKey($request), $seconds);
    }

    public function availableIn(Request $request)
    {
        return max($this->limiter->availableIn($this->throttleKey($request)), $this->limiter->availableIn($this->accountKey($request)));
    }

    public function clear(Request $request)
    {
        $this->limiter->clear($this->throttleKey($request));
        $this->limiter->clear($this->accountKey($request));
    }

    protected function throttleKey(Request $request)
    {
        return 'login|'.$request->ip();
    }

    /** The address is hashed: the cache never holds an email. */
    protected function accountKey(Request $request): string
    {
        return 'login-account|'.hash('sha256', Str::lower(trim((string) $request->input(Fortify::username()))));
    }
}
