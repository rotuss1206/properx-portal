<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Passkeys\Actions\DeletePasskey;
use Laravel\Passkeys\Passkey;
use Symfony\Component\HttpFoundation\Response;

/**
 * A passkey can be deleted unless it is the person's last two-factor method while one is required
 * (Spec 8, KEENEY rule), like the authenticator app (App\Auth\KeepRequiredTwoFactor).
 */
class KeepLastPasskey extends DeletePasskey
{
    public function __invoke(Authenticatable $user, Passkey $passkey): void
    {
        abort_if(
            $user instanceof User
                && $user->requiresTwoFactor()
                && ! $user->hasAuthenticatorApp()
                && ! $user->hasEmailCodes()
                && $user->passkeys()->whereKeyNot($passkey->getKey())->doesntExist(),
            Response::HTTP_FORBIDDEN,
            'Two-factor authentication is required: add another method before removing this passkey.',
        );

        parent::__invoke($user, $passkey);
    }
}
