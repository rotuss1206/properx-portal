@use('App\Enums\TwoFactorMethod')
@php
    // A passkey can always be added (one per device); the app and emailed codes are on or off.
    $selectable = fn (TwoFactorMethod $method) => $method === TwoFactorMethod::Passkey || ! $user->hasTwoFactorMethod($method);
    $removalError = $errors->remove->first();
@endphp
<x-security.setup-layout
    :step="$enrolled ? null : 1"
    method="choose"
    :title="$enrolled ? 'Your sign-in methods' : 'Protect your account'"
    :eyebrow="$enrolled ? 'Two-factor authentication' : 'Set up two-factor authentication'"
>
    @if (session('status'))
        <p class="ppx-notice ppx-notice--success" role="status">{{ session('status') }}</p>
    @endif
    @if ($removalError)
        <p class="ppx-notice ppx-notice--danger" role="alert">{{ $removalError }}</p>
    @endif

    @if ($enrolled)
        <p class="ppx-setup__text">These are the ways you can prove a sign-in is yours. Keep at least one. Two is better: if you lose a device, the other still lets you in.</p>
        @if ($user->hasOnlyWeakTwoFactor())
            <p class="ppx-notice ppx-notice--warning" role="note"><strong>Your account has basic protection only.</strong> Emailed codes are the weakest of the methods below: anyone who gets into your mailbox can get the code. Add a passkey or an authenticator app for stronger protection.</p>
        @endif
    @else
        <p class="ppx-setup__text">Two-factor authentication adds a second proof that it's really you when you sign in. Someone who learns your password still can't get in. It's required for every ProPerX Alliance account and takes about two minutes.</p>
        <p class="ppx-setup__text">Choose how you want to confirm it's you. The methods are listed from most to least secure, and you can add another one later.</p>
    @endif

    <form method="POST" action="{{ route('security.two-factor.start') }}" class="ppx-setup__form" id="ppx-setup-start">
        @csrf
        <fieldset class="ppx-setup__methods">
            <legend class="ppx-visually-hidden">{{ $enrolled ? 'Add a method' : 'Choose a method' }}</legend>

            @foreach ($methods as $method)
                @php
                    $on = $user->hasTwoFactorMethod($method);
                    $id = 'method-'.$method->value;
                @endphp
                <div @class(['ppx-method', 'is-on' => $on]) @if ($method === TwoFactorMethod::Passkey) data-ppx-passkey-option @endif>
                    <div class="ppx-method__head">
                        @if ($selectable($method))
                            <input class="ppx-method__radio" type="radio" name="method" id="{{ $id }}" value="{{ $method->value }}" required aria-describedby="{{ $id }}-about" @checked(old('method') === $method->value)>
                        @endif
                        <label class="ppx-method__name" @if ($selectable($method)) for="{{ $id }}" @endif>
                            {{ $on && $method === TwoFactorMethod::Passkey ? 'Add another passkey' : $method->label() }}
                        </label>
                        @if ($on)
                            <x-ppx.badge variant="success">On</x-ppx.badge>
                        @elseif ($method === TwoFactorMethod::Passkey)
                            <span class="ppx-method__pick">Recommended</span>
                        @endif
                    </div>

                    <p class="ppx-method__rating">
                        <span @class(['ppx-meter', 'ppx-meter--'.$method->strength()]) aria-hidden="true"><i></i><i></i><i></i></span>
                        <x-ppx.badge :variant="$method->badge()" :dot="false">{{ $method->rating() }}</x-ppx.badge>
                    </p>

                    <div class="ppx-method__about" id="{{ $id }}-about">
                        <p>{{ $method->summary() }}</p>
                        <p><strong>How secure:</strong> {{ $method->security() }}</p>
                        <p><strong>You need:</strong> {{ $method->needs() }}</p>
                    </div>

                    @if ($method === TwoFactorMethod::Passkey)
                        <p class="ppx-method__note" data-ppx-passkey-unsupported hidden>This browser can't use passkeys. Choose another method, or open this page in a current version of Chrome, Edge, Safari or Firefox.</p>
                    @endif

                    @if ($on && $method === TwoFactorMethod::Passkey)
                        <ul class="ppx-method__keys" aria-label="Your passkeys">
                            @foreach ($passkeys as $passkey)
                                <li>
                                    <span class="ppx-method__key">
                                        <strong>{{ $passkey->name }}</strong>
                                        <span>{{ $passkey->authenticator ? $passkey->authenticator.' · ' : '' }}added {{ $passkey->created_at->format('j M Y') }}{{ $passkey->last_used_at ? ' · last used '.$passkey->last_used_at->format('j M Y') : '' }}</span>
                                    </span>
                                    @include('security.two-factor.remove', ['form' => 'remove-passkey-'.$passkey->id, 'what' => 'the passkey "'.$passkey->name.'"'])
                                </li>
                            @endforeach
                        </ul>
                    @elseif ($on)
                        @include('security.two-factor.remove', ['form' => 'remove-'.$method->value, 'what' => mb_strtolower($method->label()).($method === TwoFactorMethod::Email ? 's' : '')])
                    @endif
                </div>
            @endforeach
        </fieldset>

        @error('method')
            <p class="ppx-setup__error" role="alert">{{ $message }}</p>
        @enderror

        @if ($askPassword)
            <div class="ppx-field">
                <label class="ppx-field__label" for="password">Confirm your password to continue</label>
                <input class="ppx-field__input" id="password" type="password" name="password" autocomplete="current-password" required @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                @error('password')
                    <p class="ppx-setup__error" id="password-error" role="alert">{{ $message }}</p>
                @enderror
            </div>
        @endif

        <div class="ppx-setup__actions">
            @if ($enrolled)
                <a class="ppx-setup__back" href="{{ $home }}">Back to the portal</a>
            @endif
            <button type="submit" class="ppx-btn ppx-btn--primary">{{ $enrolled ? 'Add this method' : 'Continue' }}</button>
        </div>
    </form>

    {{-- The "Remove" buttons above belong to these forms (a form cannot sit inside another). --}}
    @if ($enrolled)
        @foreach ($methods as $method)
            @if ($method !== TwoFactorMethod::Passkey && $user->hasTwoFactorMethod($method))
                <form method="POST" action="{{ route('security.two-factor.remove', $method->value) }}" id="remove-{{ $method->value }}">@csrf</form>
            @endif
        @endforeach
        @foreach ($passkeys as $passkey)
            <form method="POST" action="{{ route('security.two-factor.passkey.remove', $passkey) }}" id="remove-passkey-{{ $passkey->id }}">@csrf</form>
        @endforeach
    @endif
</x-security.setup-layout>
