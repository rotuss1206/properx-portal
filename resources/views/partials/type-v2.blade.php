{{-- The new look's fonts and type (App\Support\PortalLook): after the page's other stylesheets, only with the switch on. --}}
@if (\App\Support\PortalLook::v2())
    <link rel="preload" href="{{ asset('portal/fonts/geist-sans-latin-400-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ \App\Support\PortalAsset::url('fonts-v2.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\PortalAsset::url('type-v2.css') }}">
@endif
