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
    <link rel="stylesheet" href="{{ \App\Support\PortalAsset::url('fonts-v2.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\PortalAsset::url('join-v2.css') }}">
    @livewireStyles
</head>
<body class="jv2">
@isset($heading)
    {{-- The invitation and set-up link pages (App\Support\PortalLook::joinLayout): the current views, drawn in the new
         look by .jv2-legacy (join-v2.css), with the page's name in the header. --}}
    <x-join-v2.header :title="$heading" />
    <main class="jv2-main is-narrow">
        <div class="jv2-legacy">{{ $slot }}</div>
    </main>
@else
    {{-- The header (logo, "Saved", "Finish later") is drawn by the wizard's own view: it follows its state. --}}
    {{ $slot }}
@endisset

{{-- A request that did not get through (join-connection.js); outside the wizard, so Livewire leaves it alone. --}}
<p class="jv2-connection" id="join-connection" role="alert" hidden></p>

<p class="jv2-footer">Questions? Contact ProPerX Alliance.</p>
@livewireScripts
<script src="{{ \App\Support\PortalAsset::url('join-csv.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
<script src="{{ \App\Support\PortalAsset::url('join-focus.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
<script src="{{ \App\Support\PortalAsset::url('join-masks.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
<script src="{{ \App\Support\PortalAsset::url('join-steps.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
<script src="{{ \App\Support\PortalAsset::url('join-connection.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
@if (app(\App\Services\Addresses\AddressLookup::class)->enabled())
<script src="{{ \App\Support\PortalAsset::url('join-address.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
@endif
@if (\App\Services\Agencies\AgencyCheckout::isConfigured() && request()->routeIs('join.agency'))
    {{-- Stripe.js from Stripe only (its terms; the CSP allows js.stripe.com on this page). --}}
    <script src="https://js.stripe.com/v3/" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
    <script src="{{ \App\Support\PortalAsset::url('join-payment-v2.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
@endif
</body>
</html>
