<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ?? 'Enroll your agency' }} · ProPerX Alliance</title>
    @include('partials.favicons')
    {{-- The wizard's new look (portal.registration.wizard_v2): its own stylesheet and self-hosted fonts. --}}
    <link rel="preload" href="{{ asset('portal/fonts/geist-sans-latin-400-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('portal/fonts/montserrat-latin-700-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ \App\Support\PortalAsset::url('join-v2.css') }}">
    @livewireStyles
</head>
<body class="jv2">
{{-- The header (logo, "Saved", "Finish later") is drawn by the wizard's own view: it follows its state. --}}
{{ $slot }}

<p class="jv2-footer">Questions? Contact ProPerX Alliance.</p>
@livewireScripts
<script src="{{ \App\Support\PortalAsset::url('join-csv.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
<script src="{{ \App\Support\PortalAsset::url('join-focus.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
<script src="{{ \App\Support\PortalAsset::url('join-masks.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
<script src="{{ \App\Support\PortalAsset::url('join-steps.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
@if (\App\Services\Agencies\AgencyCheckout::isConfigured() && request()->routeIs('join.agency'))
    {{-- Stripe.js from Stripe only (its terms; the CSP allows js.stripe.com on this page). --}}
    <script src="https://js.stripe.com/v3/" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
    <script src="{{ \App\Support\PortalAsset::url('join-payment-v2.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
@endif
</body>
</html>
