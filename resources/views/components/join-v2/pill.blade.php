{{-- A pill radio (person type). The attributes go to the radio input (wire:model, name, value). --}}
@props(['label'])
<label class="jv2-pill">
    <input type="radio" {{ $attributes }}>
    <span>{{ $label }}</span>
</label>
