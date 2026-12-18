@props(['page', 'title', 'notifyOpen' => false, 'notifyExtra' => null, 'parent' => null, 'styles' => []])
{{--
    Member area layout: sidebar, header, content. Styles:
    public/portal/tokens.css, sidebar.css (shared with Nova) and member.css; behaviour:
    public/portal/member.js (collapse, mobile drawer, account menu) and notify.js (the
    notifications panel, open by default where notifyOpen is set), loaded with the CSP nonce.
    $styles: a page's own stylesheets (file names under public/portal), after the shared ones.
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
    <link rel="stylesheet" href="{{ \App\Support\PortalAsset::url('notify.css') }}">
    @foreach ($styles as $style)
        <link rel="stylesheet" href="{{ \App\Support\PortalAsset::url($style) }}">
    @endforeach
    @include('partials.type-v2')
    {{-- Not deferred: apply the remembered sidebar and panel state before the first paint. --}}
    <script src="{{ \App\Support\PortalAsset::url('member.js') }}" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
    <script src="{{ \App\Support\PortalAsset::url('notify.js') }}" data-context="{{ $notifyOpen ? 'member-dashboard' : 'member' }}" data-default="{{ $notifyOpen ? 'open' : 'closed' }}" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
    <script src="{{ \App\Support\PortalAsset::url('search.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
    {{-- Input masks for fields marked data-jv2-mask (phone, ZIP, NPN, FEIN, website, email): display only. --}}
    <script src="{{ \App\Support\PortalAsset::url('join-masks.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
    <script src="{{ \App\Support\PortalAsset::url('chips.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
    @livewireStyles
</head>
<body class="ppx-member">
    <a class="ppx-skip-link" href="#ppx-content">Skip to content</a>

    <div class="ppx-member__sidebar">
        <x-member.sidebar :page="$page" />
    </div>
    <div class="ppx-member__overlay" data-ppx-drawer-close hidden></div>

    <div class="ppx-member__main">
        <x-member.header :title="$title" :parent="$parent" />

        <main class="ppx-member__content" id="ppx-content" tabindex="-1">
            <x-member.membership-banner />
            <x-member.license-banner />
            {{ $slot }}
        </main>
    </div>

    <x-member.notify-panel :extra="$notifyExtra" />

    {{-- CSP-safe Livewire build from Livewire's own route, with the request's nonce. --}}
    @livewireScripts
</body>
</html>
