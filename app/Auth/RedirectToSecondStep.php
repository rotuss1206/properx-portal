<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Nova\Auth\Actions\RedirectIfTwoFactorAuthenticatable;

/**
 * After a right password, which second step the person gets. Fortify knows one: the authenticator
 * app's code. Someone whose methods are a passkey or emailed codes (App\Enums\TwoFactorMethod) has
 * no TOTP secret, and Fortify would sign them in on the password alone. They go to the portal's
 * own second step instead (App\Http\Controllers\Security\SignInVerificationController), still
 * signed out, with the same pending login Fortify's challenge uses.
 */
class RedirectToSecondStep extends RedirectIfTwoFactorAuthenticatable
{
    /**
     * @param  Request  $request
     * @param  callable  $next
     * @return mixed
     */
    public function handle($request, $next)
    {
        $user = $this->validateCredentials($request);

        if (! $user instanceof User || ! $user->hasConfirmedTwoFactor()) {
            return $next($request);
        }

        if ($user->hasAuthenticatorApp()) {
            return $this->twoFactorChallengeResponse($request, $user);
        }

        $request->session()->put([
            'login.id' => $user->getKey(),
            'login.remember' => $request->boolean('remember'),
        ]);

        TwoFactorAuthenticationChallenged::dispatch($user);

        if ($user->hasEmailCodes()) {
            app(EmailCodes::class)->send($user);
        }

        $url = route('security.sign-in');

        // Nova's sign-in page follows "redirect" with a full page load.
        return $request->wantsJson() ? response()->json(['redirect' => $url]) : redirect($url);
    }
}
