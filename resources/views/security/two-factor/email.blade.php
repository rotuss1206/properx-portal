<x-security.setup-layout :step="2" method="email" title="Enter the code we emailed you">
    @if (session('status'))
        <p class="ppx-notice ppx-notice--info" role="status">{{ session('status') }}</p>
    @endif

    <p class="ppx-setup__text">We sent a 6-digit code to <strong>{{ $address }}</strong>. It can take a minute to arrive, so check your spam folder too. The code works for {{ $minutes }} minutes.</p>

    <form method="POST" action="{{ route('security.two-factor.email.confirm') }}" class="ppx-setup__form">
        @csrf
        <div class="ppx-field">
            <label class="ppx-field__label" for="code">6-digit code</label>
            <input class="ppx-field__input ppx-setup__code" id="code" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" autofocus required @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
            @error('code')
                <p class="ppx-setup__error" id="code-error" role="alert">{{ $message }}</p>
            @enderror
        </div>
        <div class="ppx-setup__actions">
            <a class="ppx-setup__back" href="{{ route('security.two-factor') }}">Back</a>
            <button type="submit" class="ppx-btn ppx-btn--primary">Verify</button>
        </div>
    </form>

    <form method="POST" action="{{ route('security.two-factor.email.resend') }}" class="ppx-setup__resend">
        @csrf
        <span>No email?</span>
        <button type="submit" class="ppx-setup__link">Send a new code</button>
    </form>

    <p class="ppx-notice ppx-notice--warning" role="note"><strong>Basic protection.</strong> From now on we email you a new code each time you sign in with your password. Anyone who gets into your mailbox can read it, so protect your email with a strong password and its own two-step sign-in. A <a class="ppx-link" href="{{ route('security.two-factor') }}">passkey or an authenticator app</a> protects your account better.</p>
</x-security.setup-layout>
