<?php

namespace App\Auth;

use App\Enums\TwoFactorMethod;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Symfony\Component\HttpFoundation\Response;

/**
 * Two-factor authentication stays on while it is required (Spec 8, KEENEY rule). Fortify's disable
 * route is still registered, also under /nova/user-security, so the action itself refuses to take
 * away a person's last method, whatever the page shows. With another method left (a passkey,
 * emailed codes) the authenticator app can go; the recovery codes stay, which Fortify would delete.
 * With NOVA_REQUIRE_2FA=false (local only) Fortify's behaviour returns.
 */
class KeepRequiredTwoFactor extends DisableTwoFactorAuthentication
{
    /**
     * @param  mixed  $user
     */
    public function __invoke($user): void
    {
        if (! $user->requiresTwoFactor()) {
            parent::__invoke($user);

            return;
        }

        $others = array_filter($user->twoFactorMethods(), fn (TwoFactorMethod $method) => $method !== TwoFactorMethod::App);

        abort_if($others === [], Response::HTTP_FORBIDDEN, 'Two-factor authentication is required and cannot be turned off.');

        if ($user->two_factor_secret !== null) {
            $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();

            TwoFactorAuthenticationDisabled::dispatch($user);
        }
    }
}
