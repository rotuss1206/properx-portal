{{--
    One address of the agency in the new look (member/agency-v2), the enrollment's fields (App\Support\AgencyAddress).
    A stored line the portal cannot read back is shown above empty fields, as in member/agency-address.
--}}
<fieldset class="jv2-fieldset pav2-address">
    <legend class="jv2-label">{{ $legend }}</legend>
    @if ($stored)
        <p class="jv2-hint">Currently: {{ $stored }}. Enter it again in these fields to change it.</p>
    @endif
    <x-agency-v2.field :name="$prefix.'.line1'" label="Street address" :value="$values['line1'] ?? ''" required :hint="$hint"
        :autocomplete="$prefix === 'legal_address' ? 'address-line1' : 'section-mailing address-line1'" />
    <x-agency-v2.field :name="$prefix.'.line2'" label="Suite, unit or floor" :value="$values['line2'] ?? ''"
        :autocomplete="$prefix === 'legal_address' ? 'address-line2' : 'section-mailing address-line2'" />
    <div class="jv2-grid jv2-grid-address">
        <x-agency-v2.field :name="$prefix.'.city'" label="City" :value="$values['city'] ?? ''" required maxlength="100"
            :autocomplete="$prefix === 'legal_address' ? 'address-level2' : 'section-mailing address-level2'" />
        <x-agency-v2.field :name="$prefix.'.state'" label="State" :value="$values['state'] ?? ''" :options="\App\Support\UsStates::ALL" required
            :autocomplete="$prefix === 'legal_address' ? 'address-level1' : 'section-mailing address-level1'" />
        <x-agency-v2.field :name="$prefix.'.zip'" label="ZIP" :value="$values['zip'] ?? ''" required data-jv2-mask="zip" inputmode="numeric" maxlength="10"
            :autocomplete="$prefix === 'legal_address' ? 'postal-code' : 'section-mailing postal-code'" />
    </div>
</fieldset>
