{{--
    A choice card (screen 1): radio, the icon tile ($image, 48 x 48 with its own colour), the title, and the
    slot as the description. The attributes go to the radio input.
--}}
@props(['title', 'image' => null])
<label class="jv2-choice">
    <span class="jv2-choice-head">
        <input type="radio" {{ $attributes }}>
        @if ($image)
            <img class="jv2-choice-icon" src="{{ asset($image) }}" alt="" width="48" height="48">
        @endif
        <span class="jv2-choice-title">{{ $title }}</span>
    </span>
    <span class="jv2-choice-text">{{ $slot }}</span>
</label>
