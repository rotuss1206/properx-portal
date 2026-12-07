{{--
    The white page header: logo, the page's name and, on the wizard's screens, "Saved" (once a draft
    exists) and "Finish later" (from screen 3, as "Save and continue later" before: Agency spec 5.6).
--}}
@props(['title' => 'Agency enrollment', 'saved' => false, 'finishLater' => false, 'finishLaterOpen' => false])
<header class="jv2-header">
    <div class="jv2-header-inner">
        <img class="jv2-brand" src="{{ asset('portal/img/logo-color.svg') }}" alt="ProPerX Alliance" width="167" height="36">
        <p class="jv2-header-title">{{ $title }}</p>
        @if ($saved || $finishLater)
            <div class="jv2-header-status">
                @if ($saved)
                    <span class="jv2-saved"><x-join-v2.icon name="check" size="16" />Saved</span>
                @endif
                @if ($finishLater)
                    <button type="button" class="jv2-link jv2-link-sm" wire:click="openSaveLater"
                        aria-expanded="{{ $finishLaterOpen ? 'true' : 'false' }}" aria-controls="save-later-panel">Finish later</button>
                @endif
            </div>
        @endif
    </div>
</header>
