{{--
    Screen 4 · Agency principal (Figma 10:599). The principal is always a licensed producer
    (Agency::principalProblem), so the design's "Your person type" is not asked; Title and the SMS consent
    stay; license types are the go-live checkboxes with "Other"; the copy is PDF, JPG or PNG.
--}}
<form class="jv2-card" wire:submit="next" novalidate>
    @include('livewire.agency-registration-v2.steps.errors')

    <div class="jv2-heading">
        <h1>Agency principal</h1>
        <p class="jv2-lead">The principal manages the agency's membership and becomes person 1 on your roster.</p>
    </div>

    <div class="jv2-grid jv2-grid-2">
        <x-join-v2.input name="principal.first_name" label="First name" required autocomplete="given-name" maxlength="100" />
        <x-join-v2.input name="principal.last_name" label="Last name" required autocomplete="family-name" maxlength="100" />
        <x-join-v2.input name="principal.email" type="email" label="Email" required data-jv2-mask="email" autocomplete="email" autocapitalize="off" spellcheck="false"
            hint="This becomes your login for the agency admin." />
        <x-join-v2.input name="principal.mobile_phone" type="tel" label="Mobile phone" required data-jv2-mask="phone" inputmode="tel" autocomplete="tel" placeholder="(512) 555-0142" />
        <x-join-v2.select name="principal.title" label="Title" :options="$titles" required />
    </div>

    <x-join-v2.checkbox name="principal.sms_consent">
        Text me about my membership <span class="jv2-optional">(optional)</span>. Message and data rates may apply; reply STOP to opt out.
    </x-join-v2.checkbox>

    <div class="jv2-grid jv2-grid-2">
        <x-join-v2.input name="principal.npn" label="NPN" data-jv2-mask="npn" inputmode="numeric" autocomplete="off" maxlength="10" mono hint="7 to 10 digits, numbers only" />
        <x-join-v2.select name="principal.license_state" label="Resident license state" :options="$states" required />
    </div>

    <x-join-v2.license prefix="principal" upload="principalLicenseUpload" :file-name="$this->principal->license_file_name" :types="$this->principal->license_types" />

    <x-join-v2.checkbox name="principal.authority_confirmed" boxed>
        <strong>Required.</strong> I am authorized to enroll this agency and its people in ProPerX Alliance and to pay membership dues on their behalf.
    </x-join-v2.checkbox>

    @include('livewire.agency-registration-v2.steps.actions', ['continue' => 'Continue to add your people'])
</form>
