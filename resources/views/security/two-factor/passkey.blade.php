<x-security.setup-layout :step="2" method="passkey" title="Create a passkey">
    <p class="ppx-setup__text">A passkey lets you sign in with the same fingerprint, face or PIN that unlocks your device. There is no code to type, and at sign-in it takes the place of your password.</p>

    <ol class="ppx-guide">
        <li class="ppx-guide__step">
            <img class="ppx-guide__art" src="{{ asset('portal/img/2fa/passkey-create.svg') }}" alt="" width="160" height="110">
            <div class="ppx-guide__body">
                <h2 class="ppx-guide__title">Name this passkey and select Create passkey</h2>
                <p>Use the device you want to sign in with. Give the passkey a name that tells you where it lives.</p>
                <div class="ppx-field">
                    <label class="ppx-field__label" for="passkey-name">Passkey name</label>
                    <input class="ppx-field__input" id="passkey-name" type="text" name="name" value="{{ $suggestedName }}" maxlength="60" autocomplete="off" required>
                </div>
            </div>
        </li>

        <li class="ppx-guide__step">
            <img class="ppx-guide__art" src="{{ asset('portal/img/2fa/passkey-unlock.svg') }}" alt="" width="160" height="110">
            <div class="ppx-guide__body">
                <h2 class="ppx-guide__title">Approve it on your device</h2>
                <p>Your device asks for your fingerprint, face or PIN: Windows Hello on Windows, Touch ID or Face ID on Apple devices, your screen lock on Android. Approve it, and the passkey is saved.</p>
                <p>To keep the passkey on your phone or on a security key instead, choose that option in the same prompt and follow it (a phone scans a QR code).</p>
            </div>
        </li>

        <li class="ppx-guide__step">
            <img class="ppx-guide__art" src="{{ asset('portal/img/2fa/passkey-signin.svg') }}" alt="" width="160" height="110">
            <div class="ppx-guide__body">
                <h2 class="ppx-guide__title">Next time, choose Sign in with a passkey</h2>
                <p>On the sign-in page, select <strong>Sign in with a passkey</strong> and approve it the same way. No password and no code.</p>
            </div>
        </li>
    </ol>

    <p class="ppx-notice ppx-notice--warning" data-ppx-passkey-unsupported hidden>This browser can't create passkeys. Go back and choose another method, or open this page in a current version of Chrome, Edge, Safari or Firefox.</p>
    <noscript><p class="ppx-notice ppx-notice--warning">Creating a passkey needs JavaScript. Turn it on, or go back and choose another method.</p></noscript>
    <p class="ppx-setup__error" data-ppx-passkey-error role="alert" hidden></p>

    <div class="ppx-setup__actions">
        <a class="ppx-setup__back" href="{{ route('security.two-factor') }}">Back</a>
        <button type="button" class="ppx-btn ppx-btn--primary"
            data-ppx-passkey-create
            data-name-field="#passkey-name"
            data-options-url="{{ route('security.two-factor.passkey.options') }}"
            data-store-url="{{ route('security.two-factor.passkey.store') }}">Create passkey</button>
    </div>
</x-security.setup-layout>
