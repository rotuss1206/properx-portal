{{--
    A text field with its label, hint and error; same API as x-join.input. "mono": Geist Mono (NPN, license
    number). "(optional)" stays on the label's line; the input, hint and error share one body, so fields side
    by side line up (.jv2-grid).
--}}
@props(['name', 'label', 'type' => 'text', 'required' => false, 'hint' => null, 'model' => 'wire:model', 'mono' => false])
@php
    $id = str_replace('.', '-', $name);
    $describedBy = trim(($hint ? "{$id}-hint " : '').($errors->has($name) ? "{$id}-error" : ''));
@endphp
<div class="jv2-field">
    <label class="jv2-label" for="{{ $id }}">{{ $label }}@unless ($required) <span class="jv2-optional">(optional)</span>@endunless</label>
    <div class="jv2-field-body">
        <input id="{{ $id }}" type="{{ $type }}"
            {{ $attributes->class(['jv2-input', 'is-mono' => $mono])->merge([$model => $name, 'maxlength' => 255]) }}
            @if ($required) aria-required="true" @endif
            @if ($errors->has($name)) aria-invalid="true" @endif
            @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif>
        @if ($hint)
            <p class="jv2-hint" id="{{ $id }}-hint">{{ $hint }}</p>
        @endif
        {{ $slot }}
        <x-join-v2.error :name="$name" />
    </div>
</div>
