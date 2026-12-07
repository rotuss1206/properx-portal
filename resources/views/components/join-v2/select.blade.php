{{-- A select with its label, hint and error; same API as x-join.select. --}}
@props(['name', 'label', 'options', 'required' => false, 'hint' => null, 'placeholder' => 'Select', 'model' => 'wire:model'])
@php
    $id = str_replace('.', '-', $name);
    $describedBy = trim(($hint ? "{$id}-hint " : '').($errors->has($name) ? "{$id}-error" : ''));
@endphp
<div class="jv2-field">
    <label class="jv2-label" for="{{ $id }}">{{ $label }}@unless ($required) <span class="jv2-optional">(optional)</span>@endunless</label>
    <div class="jv2-field-body">
        <select id="{{ $id }}"
            {{ $attributes->class(['jv2-select'])->merge([$model => $name]) }}
            @if ($required) aria-required="true" @endif
            @if ($errors->has($name)) aria-invalid="true" @endif
            @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif>
            <option value="">{{ $placeholder }}</option>
            @foreach ($options as $value => $text)
                <option value="{{ $value }}">{{ $text }}</option>
            @endforeach
        </select>
        @if ($hint)
            <p class="jv2-hint" id="{{ $id }}-hint">{{ $hint }}</p>
        @endif
        <x-join-v2.error :name="$name" />
    </div>
</div>
