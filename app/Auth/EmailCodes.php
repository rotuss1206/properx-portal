<?php

namespace App\Auth;

use App\Models\User;
use App\Notifications\TwoFactorEmailCode;
use Illuminate\Support\Facades\Cache;

/**
 * The 6-digit codes of the "emailed code" two-factor method (App\Enums\TwoFactorMethod::Email):
 * used once to turn the method on and at every password sign-in after that. One code per person
 * at a time; only its keyed hash is kept, for a few minutes, and a handful of wrong tries void it.
 */
class EmailCodes
{
    /**
     * Emails a new code, unless one went out moments ago (portal.two_factor.email_code_resend_seconds).
     *
     * @return bool false when the last code is too recent to send another
     */
    public function send(User $user): bool
    {
        $pending = Cache::get($this->key($user));

        if (is_array($pending) && time() - $pending['sent_at'] < (int) config('portal.two_factor.email_code_resend_seconds')) {
            return false;
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $minutes = (int) config('portal.two_factor.email_code_minutes');

        Cache::put($this->key($user), ['hash' => $this->hash($code), 'sent_at' => time(), 'tries' => 0], now()->addMinutes($minutes));

        // Never queued: the code exists only in this email.
        $user->notifyNow(new TwoFactorEmailCode($code, $minutes));

        return true;
    }

    /**
     * A right code works once. Each wrong one counts; after the last allowed try the code is void.
     */
    public function check(User $user, string $code): bool
    {
        $pending = Cache::get($this->key($user));

        if (! is_array($pending)) {
            return false;
        }

        if (hash_equals($pending['hash'], $this->hash($code))) {
            Cache::forget($this->key($user));

            return true;
        }

        $pending['tries']++;

        if ($pending['tries'] >= (int) config('portal.two_factor.email_code_attempts')) {
            Cache::forget($this->key($user));
        } else {
            $expires = $pending['sent_at'] + (int) config('portal.two_factor.email_code_minutes') * 60;
            Cache::put($this->key($user), $pending, max(1, $expires - time()));
        }

        return false;
    }

    public function forget(User $user): void
    {
        Cache::forget($this->key($user));
    }

    /**
     * The address a code goes to, as shown on the page: enough to recognise, not the whole address.
     */
    public static function maskedAddress(User $user): string
    {
        [$name, $domain] = array_pad(explode('@', (string) $user->email, 2), 2, '');

        return mb_substr($name, 0, 1).str_repeat('•', max(2, min(6, mb_strlen($name) - 1))).'@'.$domain;
    }

    private function key(User $user): string
    {
        return 'two-factor-email-code:'.$user->getKey();
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
