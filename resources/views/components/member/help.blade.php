{{--
    The help button of the header (member area, partner area; Nova draws the same in
    resources/js/nova/header.js): a small panel with the membership team's phone and email and,
    when PORTAL_SUPPORT_URL is set, a "Contact support" link. Data: App\Support\PortalHeader::help().
    Opened and closed by public/portal/member.js ([data-ppx-menu]).
--}}
@php($help = \App\Support\PortalHeader::help())
<div class="ppx-header__account ppx-header__help">
    <button type="button" class="ppx-header__button" data-ppx-menu aria-haspopup="true" aria-expanded="false" aria-controls="ppx-help-menu" aria-label="Help">
        <x-member.icon name="help" class="ppx-header__icon" />
    </button>

    <div class="ppx-header__menu-panel ppx-header__help-panel" id="ppx-help-menu" hidden>
        <p class="ppx-header__help-title">Need help?</p>
        <p class="ppx-header__help-text">The ProPerX membership team is glad to help.</p>
        <a class="ppx-header__menu-item" href="{{ $help['phoneUrl'] }}">
            <x-member.icon name="phone" class="ppx-header__menu-icon" /> {{ $help['phone'] }}
        </a>
        <a class="ppx-header__menu-item" href="mailto:{{ $help['email'] }}">
            <x-member.icon name="mail" class="ppx-header__menu-icon" /> {{ $help['email'] }}
        </a>
        @if ($help['url'])
            <a class="ppx-header__menu-item" href="{{ $help['url'] }}" target="_blank" rel="noopener noreferrer">
                <x-member.icon name="help" class="ppx-header__menu-icon" /> Contact support
            </a>
        @endif
    </div>
</div>
