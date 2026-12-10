<?php

namespace App\Http\Controllers\Security;

use App\Auth\EmailCodes;
use App\Enums\TwoFactorMethod;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Laravel\Nova\Nova;
use Laravel\Passkeys\Actions\DeletePasskey;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Http\Requests\PasskeyRegistrationRequest;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Support\WebAuthn;

/**
 * Two-factor setup: choosing a method (App\Enums\TwoFactorMethod, each shown with how well it
 * protects), setting it up step by step, and the recovery codes after the first one. The same
 * pages later add a second method or remove one, never the last while two-factor is required.
 *
 * The authenticator app runs on Fortify's own actions, passkeys on laravel/passkeys' actions, and
 * emailed codes on App\Auth\EmailCodes. The password is not asked again right after signing in,
 * which has just proved it; later in the session it is. Until someone has a method and has
 * acknowledged their recovery codes App\Http\Middleware\RequireTwoFactor keeps the rest of the
 * portal closed.
 */
class TwoFactorSetupController extends Controller
{
    /** Time of the last sign-in (App\Listeners\RecordLogin). */
    public const FRESH_LOGIN_KEY = 'two_factor_setup.login_at';

    /** Set when the first method is confirmed, cleared once the recovery codes are acknowledged. */
    public const PENDING_CODES_KEY = 'two_factor_setup.pending_codes';

    /** Set when a code was emailed to turn emailed codes on. */
    private const EMAIL_SETUP_KEY = 'two_factor_setup.email';

    private const FRESH_LOGIN_SECONDS = 900;

    public function intro(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->redirectIfCodesPending($request)) {
            return $redirect;
        }

        $user = $request->user();

        return view('security.two-factor.intro', [
            'user' => $user,
            'methods' => TwoFactorMethod::offered(),
            'enrolled' => $user->hasConfirmedTwoFactor(),
            'passkeys' => $user->passkeys()->latest()->get(),
            'askPassword' => ! $this->passwordIsFresh($request),
            'home' => $this->home($user),
        ]);
    }

    public function start(Request $request, EnableTwoFactorAuthentication $enable, EmailCodes $codes): RedirectResponse
    {
        if ($redirect = $this->redirectIfCodesPending($request)) {
            return $redirect;
        }

        $this->confirmPassword($request);

        $user = $request->user();
        $method = TwoFactorMethod::tryFrom((string) $request->input('method', TwoFactorMethod::App->value));

        if ($method === null || ! in_array($method, TwoFactorMethod::offered(), true)) {
            return back()->withErrors(['method' => 'Choose one of the methods.']);
        }

        // One app and one mailbox per account; passkeys can be several (one per device).
        if ($method !== TwoFactorMethod::Passkey && $user->hasTwoFactorMethod($method)) {
            return redirect()->route('security.two-factor');
        }

        if ($method === TwoFactorMethod::Passkey) {
            return redirect()->route('security.two-factor.passkey');
        }

        if ($method === TwoFactorMethod::Email) {
            $codes->send($user);
            $request->session()->put(self::EMAIL_SETUP_KEY, true);
            AuditLog::record('mfa_setup_started', $user, details: ['method' => $method->value]);

            return redirect()->route('security.two-factor.email');
        }

        // An unfinished earlier attempt keeps its secret: it may already be in the person's app.
        if ($user->two_factor_secret === null) {
            $enable($user);
            AuditLog::record('mfa_setup_started', $user, details: ['method' => $method->value]);
        }

        return redirect()->route('security.two-factor.scan');
    }

    public function scan(Request $request): Response|RedirectResponse
    {
        if ($redirect = $this->redirectIfAppNotReady($request)) {
            return $redirect;
        }

        $user = $request->user();

        return response()->view('security.two-factor.scan', [
            'qrCode' => $user->twoFactorQrCodeSvg(),
            'setupKey' => implode(' ', str_split(decrypt($user->two_factor_secret), 4)),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function verifyForm(Request $request): View|RedirectResponse
    {
        return $this->redirectIfAppNotReady($request) ?? view('security.two-factor.verify');
    }

    public function verify(Request $request, ConfirmTwoFactorAuthentication $confirm): RedirectResponse
    {
        if ($redirect = $this->redirectIfAppNotReady($request)) {
            return $redirect;
        }

        $code = preg_replace('/\s+/', '', (string) $request->input('code'));

        if (preg_match('/^\d{6}$/', $code) !== 1) {
            return back()->withErrors(['code' => 'Enter the 6-digit code shown in your app.']);
        }

        $user = $request->user();
        $first = ! $user->hasConfirmedTwoFactor();

        try {
            $confirm($user, $code);
        } catch (ValidationException) {
            AuditLog::record('mfa_code_rejected', $user);

            return back()->withErrors(['code' => "That code didn't work. Codes change every 30 seconds: enter the one your app shows now, and check that your device's clock is right."]);
        }

        return redirect($this->afterAdding($request, $user, TwoFactorMethod::App, $first));
    }

    public function passkey(Request $request): View|RedirectResponse
    {
        return $this->redirectIfNotFresh($request) ?? view('security.two-factor.passkey', [
            'suggestedName' => $this->suggestedPasskeyName($request),
        ]);
    }

    /**
     * What the browser needs to create a passkey (laravel/passkeys keeps the challenge in the session).
     */
    public function passkeyOptions(Request $request, GenerateRegistrationOptions $generate): JsonResponse
    {
        if ($this->redirectIfNotFresh($request)) {
            return $this->reload();
        }

        $options = $generate($request->user());

        $request->session()->put('passkey.registration_options', WebAuthn::toJson($options));

        return response()->json(['options' => WebAuthn::toBrowserArray($options)])
            ->header('Cache-Control', 'no-store, private');
    }

    public function passkeyStore(PasskeyRegistrationRequest $request, StorePasskey $store): JsonResponse
    {
        if ($this->redirectIfNotFresh($request)) {
            return $this->reload();
        }

        $user = $request->user();
        $first = ! $user->hasConfirmedTwoFactor();

        $store($user, trim($request->string('name')->toString()), $request->credential(), $request->registrationOptions());

        AuditLog::record('mfa_enrolled', $user, details: ['method' => TwoFactorMethod::Passkey->value]);

        return response()->json(['redirect' => $this->afterAdding($request, $user, TwoFactorMethod::Passkey, $first)]);
    }

    public function email(Request $request): Response|RedirectResponse
    {
        if ($redirect = $this->redirectIfEmailNotReady($request)) {
            return $redirect;
        }

        return response()->view('security.two-factor.email', [
            'address' => EmailCodes::maskedAddress($request->user()),
            'minutes' => (int) config('portal.two_factor.email_code_minutes'),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function emailConfirm(Request $request, EmailCodes $codes): RedirectResponse
    {
        if ($redirect = $this->redirectIfEmailNotReady($request)) {
            return $redirect;
        }

        $code = preg_replace('/\s+/', '', (string) $request->input('code'));

        if (preg_match('/^\d{6}$/', $code) !== 1) {
            return back()->withErrors(['code' => 'Enter the 6-digit code from the email.']);
        }

        $user = $request->user();

        if (! $codes->check($user, $code)) {
            AuditLog::record('mfa_code_rejected', $user, details: ['method' => TwoFactorMethod::Email->value]);

            return back()->withErrors(['code' => "That code didn't work. Enter the newest code we emailed you, or send a new one."]);
        }

        $first = ! $user->hasConfirmedTwoFactor();

        $user->forceFill(['two_factor_email_confirmed_at' => now()])->save();
        $request->session()->forget(self::EMAIL_SETUP_KEY);

        AuditLog::record('mfa_enrolled', $user, details: ['method' => TwoFactorMethod::Email->value]);

        return redirect($this->afterAdding($request, $user, TwoFactorMethod::Email, $first));
    }

    public function emailResend(Request $request, EmailCodes $codes): RedirectResponse
    {
        if ($redirect = $this->redirectIfEmailNotReady($request)) {
            return $redirect;
        }

        return back()->with('status', $codes->send($request->user())
            ? 'We sent a new code. Older codes no longer work.'
            : 'We sent a code a moment ago. Check your inbox and spam folder, or wait a minute to send another.');
    }

    public function recovery(Request $request): Response|RedirectResponse
    {
        if (! $request->session()->get(self::PENDING_CODES_KEY)) {
            return redirect()->route('security.two-factor');
        }

        return response()->view('security.two-factor.recovery', [
            'codes' => $request->user()->recoveryCodes(),
            // The method just set up: its steps are the ones shown as done.
            'method' => ($request->user()->twoFactorMethods()[0] ?? TwoFactorMethod::App)->value,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function download(Request $request): Response|RedirectResponse
    {
        if (! $request->session()->get(self::PENDING_CODES_KEY)) {
            return redirect()->route('security.two-factor');
        }

        return response(implode("\n", $request->user()->recoveryCodes())."\n", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="properx-recovery-codes.txt"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function finish(Request $request): RedirectResponse
    {
        if (! $request->session()->get(self::PENDING_CODES_KEY)) {
            return redirect()->route('security.two-factor');
        }

        $request->validate(['saved' => ['accepted']], ['saved.accepted' => 'Tick the box once you have saved your recovery codes.']);

        $request->session()->forget([self::PENDING_CODES_KEY, self::FRESH_LOGIN_KEY]);
        AuditLog::record('mfa_recovery_codes_saved', $request->user());

        return redirect($this->home($request->user()));
    }

    /**
     * Turns the authenticator app or emailed codes off. Passkeys go one by one (removePasskey).
     */
    public function remove(Request $request, string $method, DisableTwoFactorAuthentication $disable, EmailCodes $codes): RedirectResponse
    {
        $method = TwoFactorMethod::tryFrom($method);

        abort_if($method === null || $method === TwoFactorMethod::Passkey, Response::HTTP_NOT_FOUND);

        if ($redirect = $this->redirectIfCodesPending($request)) {
            return $redirect;
        }

        $this->confirmPassword($request, 'remove');

        $user = $request->user();

        if (! $user->canRemoveTwoFactorMethod($method)) {
            return $this->lastMethodStays($user, $method);
        }

        if ($method === TwoFactorMethod::App) {
            // Audited by App\Observers\UserObserver.
            $disable($user);
        } else {
            $user->forceFill(['two_factor_email_confirmed_at' => null])->save();
            $codes->forget($user);
            AuditLog::record('mfa_disabled', $user, details: ['method' => $method->value]);
        }

        return redirect()->route('security.two-factor')->with('status', $method->label().' removed.');
    }

    public function removePasskey(Request $request, Passkey $passkey, DeletePasskey $delete): RedirectResponse
    {
        $user = $request->user();

        abort_unless((string) $passkey->user_id === (string) $user->getKey(), Response::HTTP_NOT_FOUND);

        if ($redirect = $this->redirectIfCodesPending($request)) {
            return $redirect;
        }

        $this->confirmPassword($request, 'remove');

        if ($user->passkeys()->count() === 1 && ! $user->canRemoveTwoFactorMethod(TwoFactorMethod::Passkey)) {
            return $this->lastMethodStays($user, TwoFactorMethod::Passkey);
        }

        $delete($user, $passkey);

        AuditLog::record('mfa_disabled', $user, details: ['method' => TwoFactorMethod::Passkey->value]);

        return redirect()->route('security.two-factor')->with('status', 'Passkey removed. Also delete it from the device or password manager that holds it.');
    }

    /**
     * Where the person goes once a method is on: the recovery codes after the first one, the
     * list of methods after another.
     */
    private function afterAdding(Request $request, User $user, TwoFactorMethod $method, bool $first): string
    {
        if (! $first) {
            $request->session()->flash('status', $method->label().' added.');

            return route('security.two-factor');
        }

        // The authenticator app's setup has made them already (Fortify).
        if ($user->two_factor_recovery_codes === null) {
            app(GenerateNewRecoveryCodes::class)($user);
        }

        $request->session()->put(self::PENDING_CODES_KEY, true);

        return route('security.two-factor.recovery');
    }

    private function lastMethodStays(User $user, TwoFactorMethod $method): RedirectResponse
    {
        return redirect()->route('security.two-factor')->withErrors([
            'method' => $user->hasTwoFactorMethod($method)
                ? 'This is your only two-factor method. Add another one before removing it.'
                : 'That method is not set up.',
        ], 'remove');
    }

    /**
     * Asks for the password unless it was proved moments ago.
     */
    private function confirmPassword(Request $request, string $bag = 'default'): void
    {
        if ($this->passwordIsFresh($request)) {
            return;
        }

        $request->validateWithBag($bag, ['password' => ['required', 'string', 'current_password']]);
        $request->session()->passwordConfirmed();
    }

    private function passwordIsFresh(Request $request): bool
    {
        $session = $request->session();
        $signedIn = (int) $session->get(self::FRESH_LOGIN_KEY, 0);
        $confirmed = (int) $session->get('auth.password_confirmed_at', 0);

        return time() - $signedIn < self::FRESH_LOGIN_SECONDS
            || time() - $confirmed < (int) config('auth.password_timeout', 10800);
    }

    private function redirectIfCodesPending(Request $request): ?RedirectResponse
    {
        return $request->session()->get(self::PENDING_CODES_KEY)
            ? redirect()->route('security.two-factor.recovery')
            : null;
    }

    /**
     * A method's own pages open only from the list of methods, with a fresh password.
     */
    private function redirectIfNotFresh(Request $request): ?RedirectResponse
    {
        if ($redirect = $this->redirectIfCodesPending($request)) {
            return $redirect;
        }

        return $this->passwordIsFresh($request) ? null : redirect()->route('security.two-factor');
    }

    /**
     * The QR code and the secret show only while the app is being set up.
     */
    private function redirectIfAppNotReady(Request $request): ?RedirectResponse
    {
        if ($redirect = $this->redirectIfNotFresh($request)) {
            return $redirect;
        }

        $user = $request->user();

        return $user->two_factor_secret === null || $user->hasAuthenticatorApp()
            ? redirect()->route('security.two-factor')
            : null;
    }

    private function redirectIfEmailNotReady(Request $request): ?RedirectResponse
    {
        if ($redirect = $this->redirectIfNotFresh($request)) {
            return $redirect;
        }

        return ! $request->session()->get(self::EMAIL_SETUP_KEY)
            || ! config('portal.two_factor.email_codes')
            || $request->user()->hasEmailCodes()
            ? redirect()->route('security.two-factor')
            : null;
    }

    /**
     * For the passkey page's script: the session moved on (password no longer fresh, or the
     * recovery codes are waiting), so the page it is on is out of date.
     */
    private function reload(): JsonResponse
    {
        return response()->json([
            'message' => 'This page is out of date. Reload it and try again.',
            'redirect' => route('security.two-factor'),
        ], Response::HTTP_CONFLICT);
    }

    /**
     * A first guess at what to call the passkey, from the browser's own description of the device.
     */
    private function suggestedPasskeyName(Request $request): string
    {
        $agent = (string) $request->userAgent();

        return match (true) {
            str_contains($agent, 'iPhone') => 'My iPhone',
            str_contains($agent, 'iPad') => 'My iPad',
            str_contains($agent, 'Android') => 'My Android phone',
            str_contains($agent, 'Windows') => 'My Windows computer',
            str_contains($agent, 'Macintosh') => 'My Mac',
            default => 'My device',
        };
    }

    private function home(User $user): string
    {
        // Invited agency people check their profile and give the consents next.
        if ($user->memberProfile?->mustFinishInvitation()) {
            return route('join.invitation.complete');
        }

        if (config('portal.partner_area.enabled') && $user->isPartner() && ! $user->isStaff()) {
            return route('partner.dashboard');
        }

        return config('portal.member_area.enabled') && $user->isMember() && ! $user->isStaff()
            ? route('member.dashboard')
            : Nova::url('/');
    }
}
