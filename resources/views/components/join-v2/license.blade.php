{{--
    A licensed producer's license in the new look (the client's rules, as x-join.license): license number,
    license types with "Other" and its words (pill checkboxes; the design's single select would drop the
    several types the rules allow), and a copy of the license (PDF, JPG or PNG up to 10 MB), stored when chosen.
    $prefix: "principal" or "people.entry"; $upload: the component's upload property.
--}}
@props(['prefix', 'upload', 'fileName' => '', 'types' => []])
@php
    $id = str_replace('.', '-', $prefix);
    $choices = \App\Support\LicenseTypes::choices();
    $other = in_array(\App\Support\LicenseTypes::OTHER, (array) $types, true);
    $copyRequired = \App\Support\LicenseCopy::required();
@endphp
<div class="jv2-grid jv2-grid-2">
    <x-join-v2.input :name="$prefix.'.license_number'" label="License number" required maxlength="50" autocomplete="off" mono
        hint="As printed on the resident license." />

    <fieldset class="jv2-fieldset jv2-field" @if ($errors->has($prefix.'.license_types')) aria-describedby="{{ $id }}-license_types-error" @endif>
        <legend class="jv2-label">License type(s) held</legend>
        <div class="jv2-pills">
            @foreach ($choices as $index => $choice)
                <label class="jv2-pill jv2-pill-check">
                    <input type="checkbox" wire:model.live="{{ $prefix }}.license_types" value="{{ $choice }}" id="{{ $id }}-license_types-{{ $index }}">
                    <span>{{ $choice }}</span>
                </label>
            @endforeach
        </div>
        <x-join-v2.error :name="$prefix.'.license_types'" />
    </fieldset>
</div>

@if ($other)
    <x-join-v2.input :name="$prefix.'.license_type_other'" label="Other license type" required maxlength="100" autocomplete="off" />
@endif

<x-join-v2.upload :id="$id.'-license_file'" :model="$upload" label="License copy" :file-name="$fileName" :optional="! $copyRequired"
    :accept="\App\Services\Documents\DocumentVault::acceptedExtensions()" :error="$prefix.'.license_file'"
    hint="PDF, JPG or PNG, up to 10 MB. {{ $fileName !== '' ? 'Choose another file to replace it.' : ($copyRequired ? 'ProPerX checks it before the license is verified.' : 'ProPerX checks it before the license is verified. It can also be uploaded after signing in to the member portal.') }}" />
