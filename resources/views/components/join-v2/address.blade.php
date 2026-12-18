{{--
    An address in the new look; same fields and names as x-join.address. The hint goes under the street field.
    "suggest": matching addresses while the street is typed (join-address.js), when the lookup is configured.
--}}
@props(['prefix', 'legend', 'states', 'hint' => null, 'legendId' => null, 'suggest' => false])
@php
    $listId = str_replace('.', '-', $prefix).'-line1-suggestions';
    $suggest = $suggest && app(\App\Services\Addresses\AddressLookup::class)->enabled();
@endphp
<fieldset class="jv2-fieldset">
    <legend class="jv2-legend" @if ($legendId) id="{{ $legendId }}" @endif>{{ $legend }}</legend>
    @if ($suggest)
        <x-join-v2.input :name="$prefix.'.line1'" label="Street address" required autocomplete="off" :hint="$hint"
            role="combobox" aria-autocomplete="list" aria-expanded="false" :aria-controls="$listId" :data-address-suggest="route('join.agency.addresses')">
            <div wire:ignore wire:key="{{ $listId }}">
                <ul class="jv2-suggestions" id="{{ $listId }}" role="listbox" aria-label="Matching addresses" hidden></ul>
                <p class="sr-only" id="{{ $listId }}-status" role="status"></p>
            </div>
        </x-join-v2.input>
    @else
        <x-join-v2.input :name="$prefix.'.line1'" label="Street address" required autocomplete="address-line1" :hint="$hint" />
    @endif
    <x-join-v2.input :name="$prefix.'.line2'" label="Suite, unit or floor" autocomplete="address-line2" />
    <div class="jv2-grid jv2-grid-address">
        <x-join-v2.input :name="$prefix.'.city'" label="City" required autocomplete="address-level2" maxlength="100" />
        <x-join-v2.select :name="$prefix.'.state'" label="State" :options="$states" required autocomplete="address-level1" />
        <x-join-v2.input :name="$prefix.'.zip'" label="ZIP" required data-jv2-mask="zip" autocomplete="postal-code" inputmode="numeric" maxlength="10" />
    </div>
</fieldset>
