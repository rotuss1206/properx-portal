{{-- Screen 1 · Who's joining? (Figma 10:320, mobile 10:705). On the page, no card around it. --}}
@php($partnerApplied = $this->partnerCode !== null)
<form class="jv2-open" wire:submit="next" novalidate>
    @include('livewire.agency-registration-v2.steps.errors')

    <div class="jv2-heading">
        <h1>Who's joining?</h1>
        <p class="jv2-lead">Choose one. You can always add more people later.</p>
    </div>

    @include('livewire.agency-registration-v2.steps.health-notice')

    <fieldset class="jv2-fieldset" @if ($errors->has('membership.type')) aria-describedby="membership-type-error" @endif>
        <legend class="sr-only">Membership type</legend>
        {{-- "Just me" continues on properx.org (Wizard::leaveForIndividual), the individual application. --}}
        <div class="jv2-choices">
            @if ($individualUrl)
                <x-join-v2.choice title="Just me" image="portal/img/join/just-me.svg" name="membership-type" wire:model="membership.type"
                    value="{{ \App\Livewire\AgencyRegistration\MembershipForm::INDIVIDUAL }}">
                    Individual membership for one licensed insurance professional.
                </x-join-v2.choice>
            @endif
            <x-join-v2.choice title="My agency" image="portal/img/join/my-agency.svg" name="membership-type" wire:model="membership.type"
                value="{{ \App\Livewire\AgencyRegistration\MembershipForm::AGENCY }}">
                Two or more people from your agency on one annual invoice. {{ \App\Enums\PersonType::employeesEnabled() ? 'Producers and agency employees.' : 'Licensed producers.' }}
            </x-join-v2.choice>
        </div>
        <x-join-v2.error name="membership.type" />
    </fieldset>

    @unless ($individualUrl)
        <p class="jv2-lead">Just you? Individual membership applications are on properx.org.</p>
    @endunless

    <div class="jv2-section jv2-partner">
        <x-join-v2.input name="membership.partner_code" label="Partner code" model="wire:model.blur" maxlength="50" autocomplete="off"
            mono :class="$partnerApplied ? 'is-applied' : ''"
            :hint="$partnerApplied ? null : 'Have a code from a partner association? Enter it here.'">
            @if ($partnerApplied)
                <p class="jv2-applied" id="membership-partner_code-hint">✓ {{ $this->partnerFromLink ? 'Applied from your partner link.' : 'Partner code applied.' }} We'll use whichever rate is lower: the partner rate or your agency rate.</p>
            @endif
        </x-join-v2.input>
    </div>

    {{-- What the agency enrollment asks for on screens 3 to 6, so the principal can gather it first (as in V1). --}}
    @php($copyRequired = \App\Support\LicenseCopy::required())
    <section class="jv2-section jv2-ready" aria-labelledby="before-start-title">
        <h2 id="before-start-title">Enrolling your agency? Have these ready</h2>
        <ul>
            <li><strong>Your agency:</strong> legal name, legal (street) address, main phone and billing email. If you have them, the FEIN (for invoices) and the agency NPN (entity license).</li>
            <li><strong>You, the principal:</strong> your email, mobile phone, resident license state, license number and type, and your NPN if you have it.{{ $copyRequired ? ' Also a copy of your license (PDF, JPG or PNG).' : '' }}</li>
            <li><strong>Your people:</strong> each person's name and email{{ \App\Enums\PersonType::employeesEnabled() ? ', and whether they are a licensed producer or an agency employee. For producers,' : '. For each licensed producer,' }} their resident license state, license number and type, and NPN{{ $copyRequired ? ', and a copy of their license' : '' }}.</li>
            <li><strong>Payment:</strong> a card or bank account (ACH) for the annual invoice.</li>
        </ul>
        <p class="jv2-hint">Many people? <a href="{{ route('join.agency.people-template') }}" download>Download the people template</a>, fill in one person per row, and upload it on the People step. From the Agency step on, you can save and finish later.</p>
    </section>

    @include('livewire.agency-registration-v2.steps.actions')
</form>
