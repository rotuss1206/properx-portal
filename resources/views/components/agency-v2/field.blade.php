{{--
    A field of a plain form in the enrollment's new look (x-join-v2.input / select are for Livewire). $name is
    the dotted path ("legal_address.city"), posted as legal_address[city]; the value comes back with old()
    after a failed save, and the error from the session's error bag.
--}}
@props(['name', 'label', 'value' => null, 'type' => 'text', 'options' => null, 'required' => false, 'hint' => null, 'placeholder' => 'Select'])
@php
    $id = 'agency-'.str_replace(['.', '_'], '-', $name);
    $parts = explode('.', $name);
    $field = array_shift($parts).implode('', array_map(fn ($part) => "[{$part}]", $parts));
    $current = old($name, $value);
    $invalid = $errors->has($name);
    $describedBy = trim(($hint ? "{$id}-hint " : '').($invalid ? "{$id}-error" : ''));
@endphp
<div class="jv2-field">
    <label class="jv2-label" for="{{ $id }}">{{ $label }}@unless ($required) <span class="jv2-optional">(optional)</span>@endunless</label>
    <div class="jv2-field-body">
        @if ($options !== null)
            <select id="{{ $id }}" name="{{ $field }}" {{ $attributes->class(['jv2-select']) }}
                @if ($required) aria-required="true" @endif @if ($invalid) aria-invalid="true" @endif
                @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif>
                <option value="">{{ $placeholder }}</option>
                @foreach ($options as $key => $text)
                    <option value="{{ $key }}" @selected((string) $current === (string) $key)>{{ $text }}</option>
                @endforeach
            </select>
        @else
            <input id="{{ $id }}" name="{{ $field }}" type="{{ $type }}" value="{{ $current }}"
                {{ $attributes->class(['jv2-input'])->merge(['maxlength' => 255]) }}
                @if ($required) aria-required="true" @endif @if ($invalid) aria-invalid="true" @endif
                @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif>
        @endif
        @if ($hint)
            <p class="jv2-hint" id="{{ $id }}-hint">{{ $hint }}</p>
        @endif
        {{ $slot }}
        @error($name)
            <p class="jv2-error" id="{{ $id }}-error"><x-join-v2.icon name="alert" size="16" />{{ $message }}</p>
        @enderror
    </div>
</div>
