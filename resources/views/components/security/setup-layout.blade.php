@props(['title', 'step' => null, 'method' => 'app', 'eyebrow' => 'Set up two-factor authentication', 'guest' => false])
{{--
    The two-factor setup pages (App\Http\Controllers\Security\TwoFactorSetupController) and the
    second step of signing in (SignInVerificationController, "guest": nobody is signed in yet).
    Styles: public/portal/tokens.css, components.css, setup-2fa.css; behaviour: setup-2fa.js and,
    for passkeys, passkey.js. The steps shown depend on the method being set up; without "step"
    (the list of methods, signing in) there is no progress row.
--}}
@php($steps = [
    'choose' => [1 => 'Choose', 2 => 'Set up', 3 => 'Save codes'],
    'app' => [1 => 'Choose', 2 => 'Scan', 3 => 'Verify', 4 => 'Save codes'],
    'passkey' => [1 => 'Choose', 2 => 'Create passkey', 3 => 'Save codes'],
    'email' => [1 => 'Choose', 2 => 'Enter code', 3 => 'Save codes'],
][$method] ?? [])
<!DOCTYPE html>
<html lang="en"@if (\App\Support\PortalLook::v2()) class="{{ \App\Support\PortalLook::HTML_CLASS }}"@endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} · ProPerX Alliance</title>
    @include('partials.favicons')
    <link rel="stylesheet" href="{{ \App\Support\PortalAsset::url('tokens.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\PortalAsset::url('components.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\PortalAsset::url('setup-2fa.css') }}">
    @include('partials.type-v2')
    <script src="{{ \App\Support\PortalAsset::url('passkey.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
    <script src="{{ \App\Support\PortalAsset::url('setup-2fa.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
</head>
<body class="ppx-setup">
    <header class="ppx-setup__top">
        <img class="ppx-setup__logo" src="{{ asset('portal/img/logo-color.svg') }}" alt="ProPerX Alliance">
        @if ($guest)
            <a class="ppx-setup__signout" href="{{ \Laravel\Nova\Nova::url('/login') }}">Back to sign in</a>
        @else
            <form method="POST" action="{{ route('nova.logout') }}">
                @csrf
                <button type="submit" class="ppx-setup__signout">Sign out</button>
            </form>
        @endif
    </header>

    <main class="ppx-setup__main">
        <p class="ppx-setup__eyebrow">{{ $eyebrow }}</p>

        @if ($step !== null)
            <ol class="ppx-setup__steps" aria-label="Setup progress">
                @foreach ($steps as $number => $label)
                    <li @class(['ppx-setup__step', 'is-done' => $number < $step, 'is-current' => $number === $step]) @if ($number === $step) aria-current="step" @endif>
                        <span class="ppx-setup__dot" aria-hidden="true">{{ $number < $step ? '✓' : $number }}</span>
                        <span class="ppx-setup__label">{{ $label }}<span class="ppx-visually-hidden">{{ $number < $step ? ', done' : '' }}</span></span>
                    </li>
                @endforeach
            </ol>
        @endif

        <section class="ppx-card ppx-setup__card" aria-labelledby="ppx-setup-title">
            <h1 class="ppx-setup__title" id="ppx-setup-title">{{ $title }}</h1>
            {{ $slot }}
        </section>
    </main>
</body>
</html>
