{{-- An address in the new look; same fields and names as x-join.address. The hint goes under the street field. --}}
@props(['prefix', 'legend', 'states', 'hint' => null, 'legendId' => null])
<fieldset class="jv2-fieldset">
    <legend class="jv2-legend" @if ($legendId) id="{{ $legendId }}" @endif>{{ $legend }}</legend>
    <x-join-v2.input :name="$prefix.'.line1'" label="Street address" required autocomplete="address-line1" :hint="$hint" />
    <x-join-v2.input :name="$prefix.'.line2'" label="Suite, unit or floor" autocomplete="address-line2" />
    <div class="jv2-grid jv2-grid-address">
        <x-join-v2.input :name="$prefix.'.city'" label="City" required autocomplete="address-level2" maxlength="100" />
        <x-join-v2.select :name="$prefix.'.state'" label="State" :options="$states" required autocomplete="address-level1" />
        <x-join-v2.input :name="$prefix.'.zip'" label="ZIP" required data-jv2-mask="zip" autocomplete="postal-code" inputmode="numeric" maxlength="10" />
    </div>
</fieldset>
