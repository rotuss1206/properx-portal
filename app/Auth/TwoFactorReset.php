<?php

namespace App\Auth;

use App\Enums\TwoFactorMethod;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\TwoFactorWasReset;
use Illuminate\Support\Facades\DB;

/**
 * Staff's way out for someone locked out of their account: every two-factor method they had (the
 * authenticator app, their passkeys, emailed codes) and their recovery codes are removed, they are
 * signed out everywhere, and their next sign-in (password only, this once) goes straight to
 * setting up a method again. Who may: UserPolicy::resetTwoFactor (Executive Directors).
 *
 * The password is untouched: whoever asked for the reset still needs it. The person is told by
 * email, because the request may not have come from them.
 */
class TwoFactorReset
{
    public function __construct(private readonly EmailCodes $emailCodes) {}

    /**
     * Whether there is anything to remove: a method in use, or one left over while emailed codes
     * are switched off.
     */
    public static function applies(User $user): bool
    {
        return $user->two_factor_secret !== null
            || $user->two_factor_recovery_codes !== null
            || $user->two_factor_email_confirmed_at !== null
            || $user->passkeys()->exists();
    }

    public function reset(User $user): bool
    {
        if (! self::applies($user)) {
            return false;
        }

        $methods = array_map(fn (TwoFactorMethod $method) => $method->value, $user->twoFactorMethods());

        DB::transaction(function () use ($user, $methods) {
            $passkeys = $user->passkeys()->count();
            $user->passkeys()->delete();
            $user->unsetRelation('passkeys');

            $user->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'two_factor_email_confirmed_at' => null,
            ])->save();

            AuditLog::record('mfa_reset', $user, details: ['methods' => $methods, 'passkeys' => $passkeys]);
        });

        $this->emailCodes->forget($user);
        AccountAccess::endSessions($user);

        $user->notify(new TwoFactorWasReset);

        return true;
    }
}
