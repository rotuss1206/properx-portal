{{-- A status badge: ok (tick), info, warning, neutral, navy, busy (spinner). --}}
@props(['type' => 'neutral'])
<span {{ $attributes->class(['jv2-badge', 'jv2-badge-'.($type === 'busy' ? 'info' : $type)]) }}>
    @if ($type === 'ok')
        <x-join-v2.icon name="check" size="16" />
    @elseif ($type === 'busy')
        <span class="jv2-badge-spinner" aria-hidden="true"></span>
    @endif
    {{ $slot }}
</span>
