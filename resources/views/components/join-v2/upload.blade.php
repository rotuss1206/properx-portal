{{--
    The license copy box: the file input is the real control (Livewire upload, $model), stretched invisibly
    over the box, so a click, the keyboard and a dropped file all reach it. $fileName: the file stored
    before, if any; $error: the field whose message shows under the box.
--}}
@props(['id', 'model', 'label', 'fileName' => '', 'hint' => null, 'accept' => null, 'error' => null, 'optional' => false])
@php($invalid = $error !== null && $errors->has($error))
<div class="jv2-field">
    <span class="jv2-label" id="{{ $id }}-label">{{ $label }}@if ($optional) <span class="jv2-optional">(optional)</span>@endif</span>
    <div @class(['jv2-upload', 'has-file' => $fileName !== '', 'is-invalid' => $invalid])>
        <x-join-v2.icon :name="$fileName !== '' ? 'file' : 'upload'" />
        @if ($fileName !== '')
            <span class="jv2-upload-name">{{ $fileName }}</span>
            <span class="jv2-upload-replace" aria-hidden="true">Replace</span>
        @else
            <span><span class="jv2-upload-cta">Choose a file</span> <span class="jv2-upload-or">or drag it here</span></span>
        @endif
        <input id="{{ $id }}" type="file" wire:model="{{ $model }}" @if ($accept) accept="{{ $accept }}" @endif
            aria-labelledby="{{ $id }}-label" @if ($hint) aria-describedby="{{ $id }}-hint{{ $invalid ? ' '.str_replace('.', '-', $error).'-error' : '' }}" @endif @if ($invalid) aria-invalid="true" @endif>
    </div>
    @if ($hint)
        <p class="jv2-hint" id="{{ $id }}-hint">{{ $hint }}</p>
    @endif
    <p class="jv2-hint" wire:loading wire:target="{{ $model }}">Uploading…</p>
    @if ($error !== null)
        <x-join-v2.error :name="$error" />
    @endif
    {{ $slot }}
</div>
