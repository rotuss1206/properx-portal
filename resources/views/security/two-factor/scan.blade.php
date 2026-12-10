<x-security.setup-layout :step="2" method="app" title="Connect your authenticator app">
    <p class="ppx-setup__text">An authenticator app shows a new 6-digit code every 30 seconds. Three steps connect it to your account.</p>

    <ol class="ppx-guide">
        <li class="ppx-guide__step">
            <img class="ppx-guide__art" src="{{ asset('portal/img/2fa/app-install.svg') }}" alt="" width="160" height="110">
            <div class="ppx-guide__body">
                <h2 class="ppx-guide__title">Install an authenticator app on your phone</h2>
                <p>They are free in the App Store (iPhone) and Google Play (Android). Any of these works:</p>
                <ul class="ppx-setup__apps">
                    <li>Google Authenticator</li>
                    <li>Microsoft Authenticator</li>
                    <li>1Password</li>
                </ul>
                <p>Already have one? Go straight to step 2.</p>
            </div>
        </li>

        <li class="ppx-guide__step">
            <img class="ppx-guide__art" src="{{ asset('portal/img/2fa/app-scan.svg') }}" alt="" width="160" height="110">
            <div class="ppx-guide__body">
                <h2 class="ppx-guide__title">Add an account in the app and scan this code</h2>
                <p>Open the app and tap <strong>+</strong> (or "Add account"), then choose <strong>Scan a QR code</strong>. Point your phone's camera at the square below.</p>
            </div>
            <div class="ppx-guide__wide">
                <div class="ppx-setup__qr" role="img" aria-label="QR code for your authenticator app. If you can't scan it, use the setup key below.">{!! $qrCode !!}</div>

                <details class="ppx-setup__more">
                    <summary>Can't scan it?</summary>
                    <p class="ppx-setup__text">In the app, choose "Enter a setup key" instead of scanning. Account name: ProPerX Alliance. Key:</p>
                    <div class="ppx-setup__key">
                        <code id="ppx-setup-key">{{ $setupKey }}</code>
                        <button type="button" class="ppx-btn ppx-btn--secondary ppx-btn--small" data-ppx-copy="#ppx-setup-key" hidden>Copy</button>
                    </div>
                </details>
            </div>
        </li>

        <li class="ppx-guide__step">
            <img class="ppx-guide__art" src="{{ asset('portal/img/2fa/app-code.svg') }}" alt="" width="160" height="110">
            <div class="ppx-guide__body">
                <h2 class="ppx-guide__title">Check that the app shows a code</h2>
                <p>The app now lists <strong>ProPerX Alliance</strong> with a 6-digit code. Select Continue and type that code on the next page to finish.</p>
            </div>
        </li>
    </ol>

    <div class="ppx-setup__actions">
        <a class="ppx-setup__back" href="{{ route('security.two-factor') }}">Back</a>
        <a class="ppx-btn ppx-btn--primary" href="{{ route('security.two-factor.verify') }}">Continue</a>
    </div>
</x-security.setup-layout>
