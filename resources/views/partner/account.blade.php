{{--
    The partner's account (Partner Pages brief, "Account basics"): contact details and logo, shared
    by all of the partner's logins; who can sign in; the signed-in person's password. Name, code
    and logins are ProPerX's to change.
--}}
<x-partner.layout :page="$page" :title="$title" :partner="$partner">
    <div class="ppx-agency">
        @if (session('status'))
            <p class="ppx-notice ppx-notice--success" role="status">{{ session('status') }}</p>
        @endif

        <x-ppx.card title="Partner" heading="h2" id="partner">
            <dl class="ppx-kv">
                <div class="ppx-kv__row"><dt>Name</dt><dd>{{ $partner->partner_name }}</dd></div>
                <div class="ppx-kv__row"><dt>Partner code</dt><dd>{{ $partner->code }}</dd></div>
                <div class="ppx-kv__row"><dt>Status</dt><dd><x-ppx.badge :variant="$partner->isValid() ? 'success' : 'warning'">{{ $partner->isValid() ? 'Active' : 'Paused' }}</x-ppx.badge></dd></div>
            </dl>
            <p class="ppx-partner__note">To change your name or code, contact ProPerX at {{ config('portal.partner_area.support_phone') }} or <a href="mailto:{{ config('portal.partner_area.support_email') }}">{{ config('portal.partner_area.support_email') }}</a>.</p>
        </x-ppx.card>

        <x-ppx.card title="Contact details" heading="h2" id="details">
            <form class="ppx-form" method="POST" action="{{ route('partner.account.update') }}" novalidate>
                @csrf
                @method('PATCH')
                <x-ppx.form-row name="contact_name" label="Contact person" bag="details" :value="old('contact_name', $partner->contact_name)" autocomplete="name" />
                <x-ppx.form-row name="contact_email" label="Contact email" mask="email" type="email" bag="details" :value="old('contact_email', $partner->contact_email)" autocomplete="email" hint="Where ProPerX reaches you about the partnership. It does not change anyone’s sign-in." />
                <x-ppx.form-row name="contact_phone" label="Phone" mask="phone" type="tel" bag="details" :value="old('contact_phone', $partner->contact_phone)" autocomplete="tel" hint="10-digit US number, e.g. (512) 555-0142." />
                <x-ppx.form-row name="website" label="Website" mask="website" type="url" bag="details" :value="old('website', $partner->website)" autocomplete="url" hint="Starting with https://" />
                <div class="ppx-form__actions">
                    <x-ppx.button type="submit" variant="primary">Save</x-ppx.button>
                </div>
            </form>
        </x-ppx.card>

        <x-ppx.card title="Logo" heading="h2" id="logo">
            <div class="ppx-form">
                @if ($logoUrl)
                    <p class="ppx-partner__logo"><img src="{{ $logoUrl }}" alt="{{ $partner->partner_name }} logo"></p>
                @else
                    <p class="ppx-partner__note ppx-partner__note--flush">No logo yet. ProPerX shows it beside its own on your page.</p>
                @endif

                <form method="POST" action="{{ route('partner.account.logo') }}" enctype="multipart/form-data" class="ppx-partner__upload">
                    @csrf
                    <label class="ppx-form__label" for="ppx-logo-file">{{ $logoUrl ? 'Replace the logo' : 'Upload a logo' }}</label>
                    <input class="ppx-field__input" id="ppx-logo-file" type="file" name="logo" accept=".png,.jpg,.jpeg,image/png,image/jpeg" required aria-describedby="ppx-logo-hint{{ $errors->logo->has('logo') ? ' ppx-logo-error' : '' }}" @if ($errors->logo->has('logo')) aria-invalid="true" @endif>
                    <p class="ppx-field__hint" id="ppx-logo-hint">PNG or JPG, up to {{ $logoMaxMegabytes }} MB. A PNG with a transparent background, at least 400 pixels wide, looks best.</p>
                    @if ($errors->logo->has('logo'))
                        <p class="ppx-field__error" id="ppx-logo-error">{{ $errors->logo->first('logo') }}</p>
                    @endif
                    <div class="ppx-form__actions ppx-form__actions--start">
                        <x-ppx.button type="submit" variant="primary">Upload</x-ppx.button>
                    </div>
                </form>

                @if ($logoUrl)
                    <form method="POST" action="{{ route('partner.account.logo.destroy') }}" class="ppx-partner__upload">
                        @csrf
                        @method('DELETE')
                        <x-ppx.button type="submit" variant="secondary" size="sm">Remove the logo</x-ppx.button>
                    </form>
                @endif
            </div>
        </x-ppx.card>

        <x-ppx.card title="Who can sign in" heading="h2" id="logins">
            <dl class="ppx-kv">
                @foreach ($logins as $login)
                    <div class="ppx-kv__row"><dt>{{ $login->name }}@if ($login->is(auth()->user())) (you)@endif</dt><dd>{{ $login->email }}</dd></div>
                @endforeach
            </dl>
            <p class="ppx-partner__note">Each person has a login of their own. To add or remove one, contact ProPerX.</p>
        </x-ppx.card>

        <x-ppx.card title="Password" heading="h2" id="password">
            <form class="ppx-form" method="POST" action="{{ route('partner.account.password') }}" novalidate>
                @csrf
                @method('PATCH')
                <x-ppx.form-row name="current_password" label="Current password" type="password" bag="password" autocomplete="current-password" required />
                <x-ppx.form-row name="password" label="New password" type="password" bag="password" autocomplete="new-password" required />
                <x-ppx.form-row name="password_confirmation" label="Repeat the new password" type="password" bag="password" autocomplete="new-password" required />
                <div class="ppx-form__actions">
                    <x-ppx.button type="submit" variant="primary">Change password</x-ppx.button>
                </div>
            </form>
            <p class="ppx-partner__note">Two-factor authentication is on for every login and cannot be turned off. Yours: {{ collect(auth()->user()->twoFactorMethods())->map(fn ($method) => mb_strtolower($method->label()).' ('.mb_strtolower($method->rating()).')')->join(', ', ' and ') }}. <a class="ppx-link" href="{{ route('security.two-factor') }}">Add or remove a method</a>. If you can't use any of them, sign in with a recovery code or contact ProPerX.</p>
        </x-ppx.card>
    </div>
</x-partner.layout>
