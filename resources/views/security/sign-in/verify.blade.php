{{--
    The second step of a password sign-in for people without an authenticator app, or who would
    rather not use it this time (App\Http\Controllers\Security\SignInVerificationController).
    Nobody is signed in yet.
--}}
<x-security.setup-layout title="Confirm it's you" eyebrow="Sign in" :guest="true">
    @if (session('status'))
        <p class="ppx-notice ppx-notice--info" role="status">{{ session('status') }}</p>
    @endif

    @if ($recovery && $hasRecoveryCodes)
        <p class="ppx-setup__text">Enter one of the recovery codes you saved when you set up two-factor authentication. Each code works once.</p>

        <form method="POST" action="{{ route('security.sign-in.verify') }}" class="ppx-setup__form">
            @csrf
            <div class="ppx-field">
                <label class="ppx-field__label" for="recovery_code">Recovery code</label>
                <input class="ppx-field__input" id="recovery_code" type="text" name="recovery_code" autocomplete="off" autocapitalize="none" spellcheck="false" autofocus required @error('recovery_code') aria-invalid="true" aria-describedby="recovery-error" @enderror>
                @error('recovery_code')
                    <p class="ppx-setup__error" id="recovery-error" role="alert">{{ $message }}</p>
                @enderror
                @error('code')
                    <p class="ppx-setup__error" role="alert">{{ $message }}</p>
                @enderror
            </div>
            <div class="ppx-setup__actions">
                <a class="ppx-setup__back" href="{{ route('security.sign-in') }}">Use another way</a>
                <button type="submit" class="ppx-btn ppx-btn--primary">Sign in</button>
            </div>
        </form>
    @else
        @if ($emailAddress)
            <p class="ppx-setup__text">Your password is right. Now enter the 6-digit code we emailed to <strong>{{ $emailAddress }}</strong>. It can take a minute to arrive; check your spam folder too.</p>

            <form method="POST" action="{{ route('security.sign-in.verify') }}" class="ppx-setup__form">
                @csrf
                <div class="ppx-field">
                    <label class="ppx-field__label" for="code">6-digit code</label>
                    <input class="ppx-field__input ppx-setup__code" id="code" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" autofocus required @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
                    @error('code')
                        <p class="ppx-setup__error" id="code-error" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <div class="ppx-setup__actions">
                    <button type="submit" class="ppx-btn ppx-btn--primary">Sign in</button>
                </div>
            </form>

            <form method="POST" action="{{ route('security.sign-in.resend') }}" class="ppx-setup__resend">
                @csrf
                <span>No email?</span>
                <button type="submit" class="ppx-setup__link">Send a new code</button>
            </form>
        @elseif (! $user->hasAuthenticatorApp())
            <p class="ppx-setup__text">Your password is right, but this account signs in with a passkey: one step that takes the place of both the password and a code.</p>
        @endif

        @if ($user->hasPasskey())
            <h2 class="ppx-setup__subtitle">{{ $emailAddress ? 'Or use your passkey' : 'Use your passkey' }}</h2>
            <p class="ppx-setup__text">Approve the sign-in with your fingerprint, face or device PIN.</p>
            <p class="ppx-notice ppx-notice--warning" data-ppx-passkey-unsupported hidden>This browser can't use passkeys. Open the sign-in page in a current version of Chrome, Edge, Safari or Firefox, on a device that has your passkey.</p>
            <p class="ppx-setup__error" data-ppx-passkey-error role="alert" hidden></p>
            <div class="ppx-setup__actions ppx-setup__actions--start">
                <button type="button" @class(['ppx-btn', $emailAddress ? 'ppx-btn--secondary' : 'ppx-btn--primary'])
                    data-ppx-passkey-sign-in
                    data-options-url="{{ route('security.passkey.options') }}"
                    data-login-url="{{ route('security.passkey.login') }}">Sign in with a passkey</button>
            </div>
        @endif

        <ul class="ppx-setup__other">
            @if ($user->hasAuthenticatorApp())
                <li><a class="ppx-link" href="{{ route('nova.two-factor.login') }}">Use the code from your authenticator app</a></li>
            @endif
            @if ($hasRecoveryCodes)
                <li><a class="ppx-link" href="{{ route('security.sign-in', ['recovery' => 1]) }}">Use a recovery code</a></li>
            @endif
            <li>Lost access to all of these? Phone {{ config('portal.help.phone') }} or email <a class="ppx-link" href="mailto:{{ config('portal.help.email') }}">{{ config('portal.help.email') }}</a>.</li>
        </ul>
    @endif
</x-security.setup-layout>
