/*
 * Two-factor setup pages: "Copy" buttons (hidden without JavaScript), keeping "Continue" off
 * until the recovery codes box is ticked (the server checks the box too), and the passkey
 * buttons (creating one during setup, signing in with one at the second step), which use
 * window.PpxPasskey from passkey.js. DOM APIs only (CSP).
 */
(function () {
    document.querySelectorAll('[data-ppx-copy]').forEach(function (button) {
        if (!navigator.clipboard) {
            return
        }

        button.hidden = false
        button.addEventListener('click', function () {
            var source = document.querySelector(button.getAttribute('data-ppx-copy'))
            var items = source.querySelectorAll('li')
            var text = items.length
                ? Array.prototype.map.call(items, function (item) { return item.textContent.trim() }).join('\n')
                : source.textContent.replace(/\s+/g, '')

            navigator.clipboard.writeText(text).then(function () {
                button.textContent = 'Copied'
                window.setTimeout(function () { button.textContent = 'Copy' }, 2000)
            })
        })
    })

    var form = document.querySelector('[data-ppx-saved-form]')

    if (form) {
        var box = form.querySelector('input[type="checkbox"]')
        var submit = form.querySelector('button[type="submit"]')
        var sync = function () { submit.disabled = !box.checked }

        box.addEventListener('change', sync)
        sync()
    }

    var passkeys = window.PpxPasskey
    var canUsePasskeys = !!(passkeys && passkeys.supported)

    // A browser without passkeys: say so, and take the choice or the button away.
    if (!canUsePasskeys) {
        document.querySelectorAll('[data-ppx-passkey-unsupported]').forEach(function (note) { note.hidden = false })
        document.querySelectorAll('[data-ppx-passkey-option] input[type="radio"], [data-ppx-passkey-create], [data-ppx-passkey-sign-in]')
            .forEach(function (control) { control.disabled = true })
    }

    function wire(button, busyText, run) {
        if (!button || !canUsePasskeys) {
            return
        }

        var error = document.querySelector('[data-ppx-passkey-error]')
        var idleText = button.textContent

        button.addEventListener('click', function () {
            error.hidden = true
            button.disabled = true
            button.setAttribute('aria-busy', 'true')
            button.textContent = busyText

            run().then(function (data) {
                window.location.assign(data.redirect)
            }).catch(function (problem) {
                // The page is out of date (password no longer fresh, setup already finished).
                if (problem && problem.redirect) {
                    window.location.assign(problem.redirect)

                    return
                }

                error.textContent = passkeys.message(problem, button.hasAttribute('data-ppx-passkey-create'))
                error.hidden = false
                button.disabled = false
                button.removeAttribute('aria-busy')
                button.textContent = idleText
                button.focus()
            })
        })
    }

    var create = document.querySelector('[data-ppx-passkey-create]')

    wire(create, 'Waiting for your device…', function () {
        var field = document.querySelector(create.getAttribute('data-name-field'))
        var name = field.value.trim()

        if (!name) {
            field.focus()

            return Promise.reject({ name: 'ServerError', message: 'Give the passkey a name first.' })
        }

        return passkeys.register({
            options: create.getAttribute('data-options-url'),
            store: create.getAttribute('data-store-url'),
        }, name)
    })

    var signIn = document.querySelector('[data-ppx-passkey-sign-in]')

    wire(signIn, 'Waiting for your device…', function () {
        return passkeys.signIn({
            options: signIn.getAttribute('data-options-url'),
            login: signIn.getAttribute('data-login-url'),
        })
    })
})()
