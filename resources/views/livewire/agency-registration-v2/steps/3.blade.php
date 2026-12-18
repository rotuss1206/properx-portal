{{--
    Screen 3 · Your agency (Figma 10:496). Every field of the current screen stays (the design leaves agency
    type, agency NPN, FEIN, website and "How did you hear" out, but they are required or checked for
    duplicates); "Legal address" keeps its no-PO-box rule. Laid out in the design's two columns.
--}}
<form class="jv2-card" wire:submit="next" novalidate>
    @include('livewire.agency-registration-v2.steps.errors')

    <div class="jv2-heading">
        <h1>Your agency</h1>
        <p class="jv2-lead">This is who we'll invoice each year.</p>
    </div>

    <div class="jv2-grid jv2-grid-2">
        <x-join-v2.input name="agency.legal_name" label="Agency legal name" required autocomplete="organization" />
        <x-join-v2.input name="agency.dba" label="Doing business as" />
        <x-join-v2.select name="agency.agency_type" label="Agency type" :options="$agencyTypes" required />
        <x-join-v2.input name="agency.fein" label="FEIN" data-jv2-mask="fein" inputmode="numeric" autocomplete="off" maxlength="10" placeholder="12-3456789" mono
            hint="For invoices and receipts." />
        <x-join-v2.input name="agency.agency_npn" label="Agency NPN" data-jv2-mask="npn" inputmode="numeric" autocomplete="off" maxlength="10" mono
            hint="Only if the agency holds an entity license. Numbers only." />
        <x-join-v2.input name="agency.website" type="url" label="Website" data-jv2-mask="website" inputmode="url" autocomplete="url" placeholder="www.example.com" />
        <x-join-v2.input name="agency.phone" type="tel" label="Business phone" required data-jv2-mask="phone" inputmode="tel" autocomplete="tel" placeholder="(512) 555-0142" />
        <x-join-v2.input name="agency.billing_email" type="email" label="Billing email" required data-jv2-mask="email" autocomplete="email" autocapitalize="off" spellcheck="false"
            hint="Invoices and receipts are sent here." />
    </div>

    <x-join-v2.address prefix="agency.legal_address" legend="Legal address" legend-id="agency-address-title" :states="$states"
        hint="A street address. PO boxes are not accepted." suggest />

    {{-- Asked once by Wizard::legalAddressAccepted; Continue again keeps the typed address. --}}
    @if ($addressNotice !== '')
        <x-join-v2.notice type="warning" class="jv2-address-notice" id="address-notice" role="alert" tabindex="-1">
            <p>{{ $addressNotice }}</p>
            @if ($addressSuggestion !== [])
                <p><strong>{{ $addressSuggestion['line1'] }}, {{ $addressSuggestion['city'] }}, {{ $addressSuggestion['state'] }} {{ $addressSuggestion['zip'] }}</strong></p>
                <button type="button" class="jv2-link" wire:click="useSuggestedAddress" wire:loading.attr="disabled">Use this address</button>
            @endif
        </x-join-v2.notice>
    @endif

    <x-join-v2.checkbox name="agency.mailing_same_as_legal" model="wire:model.live" class="jv2-check-strong">Mailing address is the same as legal address</x-join-v2.checkbox>

    @unless ($agency->mailing_same_as_legal)
        <x-join-v2.address prefix="agency.mailing_address" legend="Mailing address" :states="$states" />
    @endunless

    <div class="jv2-grid jv2-grid-2">
        <x-join-v2.select name="agency.referral_source" label="How did you hear about us?" :options="$referralSources" />
    </div>

    @include('livewire.agency-registration-v2.steps.actions')
</form>
