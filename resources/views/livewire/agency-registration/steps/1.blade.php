<h2>Who is joining?</h2>
<p class="lead">Choose how you want to become a member of ProPerX Alliance.</p>

<fieldset @if ($errors->has('membership.type')) aria-describedby="membership-type-error" @endif>
    <legend class="sr-only">Membership type</legend>
    {{-- "Just me" continues on properx.org (Wizard::leaveForIndividual), the individual application. --}}
    <div class="choices">
        @if ($individualUrl)
            <label class="choice">
                <input type="radio" name="membership-type" wire:model="membership.type" value="{{ \App\Livewire\AgencyRegistration\MembershipForm::INDIVIDUAL }}">
                <strong>Just me</strong>
                <span>Individual membership for one licensed insurance professional. You'll apply on properx.org.</span>
            </label>
        @endif
        <label class="choice">
            <input type="radio" name="membership-type" wire:model="membership.type" value="{{ \App\Livewire\AgencyRegistration\MembershipForm::AGENCY }}">
            <strong>My agency (2 or more)</strong>
            <span>Two or more people from your agency on one annual invoice. {{ \App\Enums\PersonType::employeesEnabled() ? 'Producers and agency employees.' : 'Licensed producers.' }}</span>
        </label>
    </div>
    <x-join.error name="membership.type" />
</fieldset>

@unless ($individualUrl)
    <p class="individual">Just you? Individual membership applications are on properx.org.</p>
@endunless

<x-join.input name="membership.partner_code" label="Partner code" model="wire:model.blur" maxlength="50" autocomplete="off"
    hint="From your MGA or FMO, if you have one." />

{{-- What the agency enrollment asks for on screens 3 to 6, so the principal can gather it first. --}}
@php($copyRequired = \App\Support\LicenseCopy::required())
<section class="before-start" aria-labelledby="before-start-title">
    <h3 class="section-title" id="before-start-title">Enrolling your agency? Have these ready</h3>
    <ul>
        <li><strong>Your agency:</strong> legal name, legal (street) address, main phone and billing email. If you have them, the FEIN (for invoices) and the agency NPN (entity license).</li>
        <li><strong>You, the principal:</strong> your email, mobile phone, resident license state, license number and type, and your NPN if you have it.{{ $copyRequired ? ' Also a copy of your license (PDF, JPG or PNG).' : '' }}</li>
        <li><strong>Your people:</strong> each person's name and email{{ \App\Enums\PersonType::employeesEnabled() ? ', and whether they are a licensed producer or an agency employee. For producers,' : '. For each licensed producer,' }} their resident license state, license number and type, and NPN{{ $copyRequired ? ', and a copy of their license' : '' }}.</li>
        <li><strong>Payment:</strong> a card or bank account (ACH) for the annual invoice.</li>
    </ul>
    <p class="hint">Many people? <a href="{{ route('join.agency.people-template') }}" download>Download the people template</a>, fill in one person per row, and upload it on the People step. From the Agency step on, you can save and finish later.</p>
</section>
