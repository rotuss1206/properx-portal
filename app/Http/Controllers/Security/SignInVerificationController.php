<?php

namespace App\Http\Controllers\Security;

use App\Auth\EmailCodes;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use Laravel\Nova\Nova;

/**
 * The second step of a password sign-in for everything but the authenticator app's code, which is
 * Fortify's page (Nova.TwoFactorChallenge): an emailed code, a recovery code, or the person's
 * passkey. Reached with a pending login only (the password was right, nobody is signed in yet:
 * App\Auth\RedirectToSecondStep, or Fortify's challenge for someone who would rather not use the
 * app this time). Signing in happens here exactly as Fortify does it after a code.
 */
class SignInVerificationController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        if (! $user = $this->pendingUser($request)) {
            return redirect(Nova::url('/login'));
        }

        // Only the authenticator app: that is Fortify's page, which takes recovery codes too.
        if (! $user->hasEmailCodes() && ! $user->hasPasskey()) {
            return redirect()->route('nova.two-factor.login');
        }

        return response()->view('security.sign-in.verify', [
            'user' => $user,
            'emailAddress' => $user->hasEmailCodes() ? EmailCodes::maskedAddress($user) : null,
            'hasRecoveryCodes' => $user->two_factor_recovery_codes !== null,
            'recovery' => $request->boolean('recovery'),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function verify(Request $request, EmailCodes $codes): mixed
    {
        if (! $user = $this->pendingUser($request)) {
            return redirect(Nova::url('/login'));
        }

        $recoveryCode = trim((string) $request->input('recovery_code'));
        $code = preg_replace('/\s+/', '', (string) $request->input('code'));

        if ($recoveryCode !== '') {
            $match = $this->matchingRecoveryCode($user, $recoveryCode);

            if ($match === null) {
                return $this->failed($user, ['recovery_code' => "That recovery code didn't work. Each code works once; check it against the ones you saved."], recovery: true);
            }

            $user->replaceRecoveryCode($match);
        } elseif (! $user->hasEmailCodes() || preg_match('/^\d{6}$/', $code) !== 1 || ! $codes->check($user, $code)) {
            return $this->failed($user, ['code' => "That code didn't work. Enter the newest code we emailed you, or send a new one."]);
        }

        event(new ValidTwoFactorAuthenticationCodeProvided($user));

        Auth::guard(config('fortify.guard'))->login($user, (bool) $request->session()->pull('login.remember', false));

        $request->session()->forget('login.id');
        $request->session()->regenerate();

        return app(TwoFactorLoginResponse::class);
    }

    public function resend(Request $request, EmailCodes $codes): RedirectResponse
    {
        if (! $user = $this->pendingUser($request)) {
            return redirect(Nova::url('/login'));
        }

        if (! $user->hasEmailCodes()) {
            return redirect()->route('security.sign-in');
        }

        return redirect()->route('security.sign-in')->with('status', $codes->send($user)
            ? 'We sent a new code. Older codes no longer work.'
            : 'We sent a code a moment ago. Check your inbox and spam folder, or wait a minute to send another.');
    }

    /**
     * The person whose password was just accepted (Fortify's pending login), if they have a
     * method at all.
     */
    private function pendingUser(Request $request): ?User
    {
        $id = $request->session()->get('login.id');
        $user = $id === null ? null : User::find($id);

        return $user !== null && $user->hasConfirmedTwoFactor() ? $user : null;
    }

    private function matchingRecoveryCode(User $user, string $given): ?string
    {
        if ($user->two_factor_recovery_codes === null) {
            return null;
        }

        foreach ($user->recoveryCodes() as $code) {
            if (hash_equals($code, $given)) {
                return $code;
            }
        }

        return null;
    }

    /**
     * @param  array<string, string>  $errors
     */
    private function failed(User $user, array $errors, bool $recovery = false): RedirectResponse
    {
        event(new TwoFactorAuthenticationFailed($user));

        return redirect()->route('security.sign-in', $recovery ? ['recovery' => 1] : [])->withErrors($errors);
    }
}
