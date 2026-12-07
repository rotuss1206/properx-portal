{{-- A checkbox with its label; same API as x-join.checkbox. "boxed": inside a light box (authority, consents). --}}
@props(['name', 'model' => 'wire:model', 'boxed' => false])
@php($id = str_replace('.', '-', $name))
<div @class(['jv2-check', 'jv2-check-box' => $boxed])>
    <input id="{{ $id }}" type="checkbox"
        {{ $attributes->merge([$model => $name]) }}
        @if ($errors->has($name)) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
    <label for="{{ $id }}">{{ $slot }}</label>
</div>
<x-join-v2.error :name="$name" />
