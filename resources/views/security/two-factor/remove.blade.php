{{--
    "Remove" for one method or passkey on the list of methods (intro.blade.php): opens a
    confirmation, with the password when it is no longer fresh. The fields belong to the form
    named by $form, which is rendered after the main form.
--}}
<details class="ppx-method__remove">
    <summary>Remove</summary>
    <div class="ppx-method__confirm">
        <p>Remove {{ $what }}? You will no longer be able to sign in with it.</p>
        @if ($askPassword)
            <div class="ppx-field">
                <label class="ppx-field__label" for="{{ $form }}-password">Your password</label>
                <input class="ppx-field__input" id="{{ $form }}-password" form="{{ $form }}" type="password" name="password" autocomplete="current-password" required>
            </div>
        @endif
        <button type="submit" form="{{ $form }}" class="ppx-btn ppx-btn--danger ppx-btn--small">Remove</button>
    </div>
</details>
