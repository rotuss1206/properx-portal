{{-- An info strip: info (grey, "i"), ok (green, tick), warning (amber), danger (red outline). --}}
@props(['type' => 'info'])
<div {{ $attributes->class(['jv2-notice', 'jv2-notice-'.$type => $type !== 'info']) }}>
    @if ($type === 'ok')
        <x-join-v2.icon name="check" size="16" class="jv2-notice-mark" />
    @elseif ($type === 'danger')
        <x-join-v2.icon name="alert" size="20" class="jv2-notice-mark" />
    @elseif ($type === 'warning')
        <x-join-v2.icon name="attention" size="20" class="jv2-notice-mark" />
    @else
        <span class="jv2-notice-mark" aria-hidden="true">i</span>
    @endif
    <div>{{ $slot }}</div>
</div>
