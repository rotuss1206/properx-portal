<?php

namespace App\Auth;

use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fortify's enable route takes force=1, which replaces the secret of a confirmed account with a new
 * one nobody has proved they hold (the account stays "confirmed"), so the person's authenticator app
 * stops working. While two-factor authentication is required that is refused like turning it off
 * (App\Auth\KeepRequiredTwoFactor). First-time setup and an unconfirmed attempt are not affected.
 *
 * Fortify also writes a new set of recovery codes with every new secret. Someone adding the app to
 * an account that already has another method (a passkey, emailed codes) keeps the codes they saved.
 */
class KeepConfirmedTwoFactorSecret extends EnableTwoFactorAuthentication
{
    /**
     * @param  mixed  $user
     * @param  bool  $force
     */
    public function __invoke($user, $force = false): void
    {
        abort_if(
            $force === true && $user->requiresTwoFactor() && $user->hasAuthenticatorApp(),
            Response::HTTP_FORBIDDEN,
            'The two-factor secret of a confirmed account cannot be replaced.',
        );

        $savedCodes = $user->hasConfirmedTwoFactor() ? $user->two_factor_recovery_codes : null;

        parent::__invoke($user, $force);

        if ($savedCodes !== null && $user->two_factor_recovery_codes !== $savedCodes) {
            $user->forceFill(['two_factor_recovery_codes' => $savedCodes])->save();
        }
    }
}
