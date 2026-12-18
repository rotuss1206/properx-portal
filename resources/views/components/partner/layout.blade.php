@props(['page', 'title', 'partner', 'staffView' => false, 'novaUrl' => null])
{{--
    Partner area layout: the member area's sidebar, header and content frame (public/portal
    tokens.css, sidebar.css, header.css, components.css, member.css) with the partner menu
    (App\Partner\PartnerMenu) and no notifications or search. partner.css adds the few classes of
    its own; partner.js the "Copy" buttons. With staffView, staff look at one partner's results:
    the menu only leads back to the partner code in Nova.
--}}
<!DOCTYPE html>
<html lang="en"@if (\App\Support\PortalLook::v2()) class="{{ \App\Support\PortalLook::HTML_CLASS }}"@endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} · ProPerX Alliance</title>
    @include('partials.favicons')
    <link rel="stylesheet" href="{{ \App\Support\PortalAsset::url('tokens.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\PortalAsset::url('sidebar.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\PortalAsset::url('header.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\PortalAsset::url('components.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\PortalAsset::url('member.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\PortalAsset::url('partner.css') }}">
    @include('partials.type-v2')
    {{-- Not deferred: apply the remembered sidebar state before the first paint. --}}
    <script src="{{ \App\Support\PortalAsset::url('member.js') }}" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
    {{-- Input masks for fields marked data-jv2-mask: display only. --}}
    <script src="{{ \App\Support\PortalAsset::url('join-masks.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
    <script src="{{ \App\Support\PortalAsset::url('partner.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
</head>
<body class="ppx-member ppx-partner">
    <a class="ppx-skip-link" href="#ppx-content">Skip to content</a>

    <div class="ppx-member__sidebar">
        <x-partner.sidebar :page="$page" :staff-view="$staffView" :nova-url="$novaUrl" />
    </div>
    <div class="ppx-member__overlay" data-ppx-drawer-close hidden></div>

    <div class="ppx-member__main">
        <x-partner.header :title="$title" :staff-view="$staffView" />

        <main class="ppx-member__content" id="ppx-content" tabindex="-1">
            @if ($staffView)
                <p class="ppx-notice ppx-notice--info" role="status">Staff view of {{ $partner->partner_name }} ({{ $partner->code }}): what this partner sees on its dashboard. <a href="{{ $novaUrl }}">Back to the partner code</a></p>
            @elseif (! $partner->isValid())
                <p class="ppx-notice ppx-notice--warning" role="status"><strong>Your partner link is paused.</strong> Your results stay here. To turn the link back on, contact ProPerX at {{ config('portal.partner_area.support_phone') }} or {{ config('portal.partner_area.support_email') }}.</p>
            @endif
            {{ $slot }}
        </main>
    </div>
</body>
</html>
