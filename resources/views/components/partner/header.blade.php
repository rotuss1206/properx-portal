@props(['title', 'staffView' => false])
{{--
    The ProPerX header (public/portal/header.css) as in the member area, without search and the
    bell: the page title, today's date, the help button and the account menu (Account, Sign out).
--}}
@php
    $person = \App\Support\PortalSidebar::for(auth()->user())['user'];
    $today = now(config('portal.schedule_timezone'));
@endphp
<header class="ppx-header">
    <button type="button" class="ppx-header__menu" data-ppx-drawer-open aria-controls="ppx-sidebar" aria-expanded="false" aria-label="Open menu">
        <span class="ppx-header__glyph ppx-header__glyph--menu" aria-hidden="true"></span>
    </button>

    <h1 class="ppx-header__title">{{ $title }}</h1>

    <div class="ppx-header__tools">
        <time class="ppx-header__date" datetime="{{ $today->toDateString() }}">{{ $today->format('l, j F Y') }}</time>

        <x-member.help />

        <div class="ppx-header__account">
            <button type="button" class="ppx-header__avatar-button" data-ppx-account aria-haspopup="true" aria-expanded="false" aria-controls="ppx-account-menu">
                <span class="ppx-header__avatar" aria-hidden="true">{{ $person['initials'] ?? '' }}</span>
                <span class="ppx-visually-hidden">Account menu for {{ $person['name'] ?? '' }}</span>
                <x-member.icon name="chevron-down" class="ppx-header__chevron" />
            </button>

            <div class="ppx-header__menu-panel" id="ppx-account-menu" hidden>
                @unless ($staffView)
                    <a class="ppx-header__menu-item" href="{{ route('partner.account') }}">
                        <x-member.icon name="profile" class="ppx-header__menu-icon" /> Account
                    </a>
                    <a class="ppx-header__menu-item" href="{{ route('partner.account') }}#password">
                        <x-member.icon name="shield" class="ppx-header__menu-icon" /> Security
                    </a>
                @endunless
                <form method="POST" action="{{ route('nova.logout') }}">
                    @csrf
                    <button type="submit" class="ppx-header__menu-item">
                        <x-member.icon name="sign-out" class="ppx-header__menu-icon" /> Sign out
                    </button>
                </form>
            </div>
        </div>
    </div>
</header>
