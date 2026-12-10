/*
 * ProPerX sign-in pages. Replaces only the markup and layout of Nova's guest pages
 * (Nova 5 pages/Login.vue, ForgotPassword.vue, ResetPassword.vue): the form state,
 * attempt() (POST /nova/login and the 2FA redirect, /nova/password/email,
 * /nova/password/reset), browser validation and server errors stay Nova's own. Render
 * functions only: the CSP has no unsafe-eval, so Vue templates cannot be compiled in
 * the browser. Styles: public/portal/login-page.css (classes only, no inline styles).
 *
 * Loaded with "defer" from resources/views/vendor/nova/partials/meta.blade.php (Nova
 * gives guests no tool scripts): it runs after window.Nova exists and before Nova
 * mounts on DOMContentLoaded, so patching the page objects takes effect. If a Nova
 * upgrade changes a page so this no longer fits, the stock page stays.
 */
(function () {
    var Vue = window.Vue

    if (!Vue || !window.Nova || !Nova.pages) {
        return
    }

    var h = Vue.h
    var settings = Nova.config('loginPage') || {}

    // Placeholder notices: at most one on screen. Repeated clicks keep the visible one;
    // a different notice replaces it.
    var current = null

    function notice(message) {
        if (current && current.toast && current.toast.el && current.toast.el.isConnected) {
            if (current.message === message) {
                return
            }

            current.toast.goAway(0)
        }

        current = { message: message, toast: Nova.$toasted.show(message, { type: 'info' }) }
    }

    function icon(className, paths, extra) {
        return h('svg', {
            class: className,
            viewBox: '0 0 24 24',
            fill: 'none',
            stroke: 'currentColor',
            'stroke-width': '1.8',
            'stroke-linecap': 'round',
            'stroke-linejoin': 'round',
            'aria-hidden': 'true',
            focusable: 'false',
        }, paths.map(function (d) { return h('path', { d: d }) }).concat(extra || []))
    }

    var ICONS = {
        shield: [
            'M20 13C20 18 16.5 20.5 12.34 21.95C12.1222 22.0238 11.8855 22.0203 11.67 21.94C7.5 20.5 4 18 4 13V6.00002C4 5.44811 4.44808 5.00002 5 5.00002C7 5.00002 9.5 3.80002 11.24 2.28002C11.6777 1.90609 12.3223 1.90609 12.76 2.28002C14.51 3.81002 17 5.00002 19 5.00002C19.5523 5.00002 20 5.44774 20 6.00002V13',
            'M9 12L11 14L15 10',
        ],
        award: [
            'M15.477 12.89L16.992 21.416C17.0268 21.6216 16.9303 21.8272 16.7499 21.9318C16.5696 22.0365 16.3433 22.0182 16.182 21.886L12.602 19.199C12.2471 18.9338 11.76 18.9338 11.405 19.199L7.81902 21.885C7.65791 22.017 7.43189 22.0352 7.25168 21.9309C7.07147 21.8265 6.9748 21.6214 7.00902 21.416L8.52302 12.89',
            'M6 8C6 11.3115 8.68851 14 12 14C15.3115 14 18 11.3115 18 8C18 4.68851 15.3115 2 12 2C8.68851 2 6 4.68851 6 8H6',
        ],
        library: ['M16 6L20 20', 'M12 6V20', 'M8 8V20', 'M4 4V20'],
        device: [
            'M7 2H17C18.1038 2 19 2.89617 19 4V20C19 21.1038 18.1038 22 17 22H7C5.89617 22 5 21.1038 5 20V4C5 2.89617 5.89617 2 7 2V2',
            'M12 18H12.01',
        ],
        key: [
            'M2.586 17.414A2 2 0 0 0 2 18.828V21a1 1 0 0 0 1 1h3a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h1a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h.172a2 2 0 0 0 1.414-.586l.814-.814a6.5 6.5 0 1 0-4-4z',
            'M16.5 7.5H16.51',
        ],
    }

    // Password reveal icon from the design: a crossed-out eye with gaps in its lines.
    // When the password is shown the slash draws out and the gaps draw in (CSS
    // stroke-dashoffset on pathLength 1), so the same lines close into an open eye.
    var REVEAL = {
        lines: [
            'M10.733 5.076C15.5201 4.50551 20.1012 7.19362 21.938 11.651C22.0213 11.8755 22.0213 12.1225 21.938 12.347C21.5705 13.238 21.0848 14.0755 20.494 14.837',
            'M14.084 14.158C12.9069 15.2949 11.0358 15.2787 9.87856 14.1215C8.72136 12.9643 8.7051 11.0932 9.84201 9.91602',
            'M17.479 17.499C14.7949 19.0889 11.5525 19.4345 8.59362 18.4459C5.63474 17.4573 3.25125 15.2321 2.06199 12.348C1.97865 12.1235 1.97865 11.8765 2.06199 11.652C2.94862 9.50186 4.50866 7.69725 6.50799 6.509',
        ],
        gaps: [
            'M6.508 6.509A10.75 10.75 0 0 1 10.733 5.076',
            'M20.494 14.837A10.75 10.75 0 0 1 17.479 17.499',
            'M9.842 9.916A3 3 0 1 1 14.084 14.158',
        ],
        slash: 'M2 2L22 22',
    }

    function revealIcon(visible) {
        return h('svg', {
            class: ['ppx-login__icon', 'ppx-login__eye', visible && 'is-open'],
            viewBox: '0 0 24 24',
            fill: 'none',
            stroke: 'currentColor',
            'stroke-width': '2',
            'stroke-linecap': 'round',
            'stroke-linejoin': 'round',
            'aria-hidden': 'true',
            focusable: 'false',
        }, REVEAL.lines.map(function (d) { return h('path', { d: d }) })
            .concat(REVEAL.gaps.map(function (d) { return h('path', { d: d, class: 'ppx-login__eye-gap', pathLength: '1' }) }))
            .concat([h('path', { d: REVEAL.slash, class: 'ppx-login__eye-slash', pathLength: '1' })]))
    }

    var FEATURES = [
        ['shield', 'License tracking & expiry reminders'],
        ['award', 'Instant membership certificate generation'],
        ['library', 'Full compliance & training library access'],
    ]

    // Images in public/portal/img, next to this script.
    var assetBase = document.currentScript ? document.currentScript.src : window.location.origin + '/portal/'

    function assetUrl(name) {
        return new URL(name, assetBase).href
    }

    // Decorative artwork (star and swooshes) from the design.
    var artworkUrl = assetUrl('img/login-art.svg')

    function artwork() {
        return h('img', { class: 'ppx-login__art', src: artworkUrl, alt: '', 'aria-hidden': 'true' })
    }

    // White logo: the panel is navy, and the package's "Wht on Blue" brings a different blue.
    function logo() {
        return h('span', { class: 'ppx-login__logo' }, [
            h('img', { class: 'ppx-login__logo-image', src: assetUrl('img/logo-white.svg'), alt: 'ProPerX Alliance' }),
        ])
    }

    // The brand panel comes in two parts so phones can show the features below the form:
    // on desktop both form one navy column left of the form (grid, see the stylesheet).
    function panelTop() {
        return h('section', { class: 'ppx-login__panel ppx-login__panel--top', 'aria-label': 'About the member portal' }, [
            logo(),
            h('div', { class: 'ppx-login__intro' }, [
                h('p', { class: 'ppx-login__tagline' }, 'Your professional membership hub.'),
                h('p', { class: 'ppx-login__lead' },
                    'Manage your licenses, certificates, tax documents, and compliance resources — all in one place.'),
            ]),
        ])
    }

    function panelBottom() {
        return h('div', { class: 'ppx-login__panel ppx-login__panel--bottom' }, [
            artwork(),
            h('ul', { class: 'ppx-login__features' }, FEATURES.map(function (feature) {
                return h('li', { class: 'ppx-login__feature' }, [
                    h('span', { class: 'ppx-login__feature-icon' }, [icon('ppx-login__icon', ICONS[feature[0]])]),
                    h('span', feature[1]),
                ])
            })),
            h('span', { class: 'ppx-login__badge' }, 'Member portal'),
        ])
    }

    // Replaces Nova's Auth layout; keeps its error and expired-session handlers.
    var Layout = {
        name: 'ProperxLoginLayout',

        setup: function (props, context) {
            var onError = function (message) {
                Nova.error(message)
            }

            var onTokenExpired = function () {
                Nova.$toasted.show('Sorry, your session has expired.', {
                    action: { onClick: function () { Nova.redirectToLogin() }, text: 'Reload' },
                    duration: null,
                    type: 'error',
                })

                setTimeout(function () { Nova.redirectToLogin() }, 5000)
            }

            Vue.onMounted(function () {
                Nova.$on('error', onError)
                Nova.$on('token-expired', onTokenExpired)
            })

            Vue.onBeforeUnmount(function () {
                Nova.$off('error', onError)
                Nova.$off('token-expired', onTokenExpired)
            })

            return function () {
                return h('div', { class: 'ppx-login' }, [
                    panelTop(),
                    h('main', { class: 'ppx-login__main' }, context.slots.default ? context.slots.default() : []),
                    panelBottom(),
                ])
            }
        },
    }


    function errorFor(vm, name) {
        return vm.form.errors.has(name) ? vm.form.errors.first(name) : null
    }

    function errorText(id, message) {
        return message ? h('p', { id: id, class: 'ppx-login__error' }, message) : null
    }

    function routeLink(href, text, className) {
        return h(Vue.resolveComponent('Link'), { href: href, class: className || 'ppx-login__link' }, { default: function () { return text } })
    }

    function forgotPasswordLink(vm) {
        if (!vm.supportsPasswordReset && vm.forgotPasswordPath === false) {
            return null
        }

        var text = vm.__('Forgot password?')

        return vm.forgotPasswordPath === false
            ? routeLink(vm.$url('/password/reset'), text)
            : h('a', { href: vm.forgotPasswordPath, class: 'ppx-login__link' }, text)
    }

    function backToSignIn(vm) {
        return h('p', { class: 'ppx-login__back' }, [
            routeLink(vm.$url('/login'), vm.__('Back to sign in'), 'ppx-login__link ppx-login__link--plain'),
        ])
    }

    // "Contact support" opens a dialog with what the Help button says once signed in (the
    // header's help panel): the membership team's phone and email and, when PORTAL_SUPPORT_URL
    // is set, the support link. Data: App\Support\PortalHeader::help().
    //
    // A native <dialog>, built once outside Vue and kept across the guest pages: showModal()
    // brings the focus trap, Escape, the backdrop and the return of focus to the link.
    var supportDialog = null

    function element(tag, attributes, children) {
        var node = document.createElement(tag)

        Object.keys(attributes || {}).forEach(function (name) { node.setAttribute(name, attributes[name]) })
        ;(children || []).forEach(function (child) {
            node.appendChild(typeof child === 'string' ? document.createTextNode(child) : child)
        })

        return node
    }

    // An icon of the portal's sprite (public/portal/img/icons.svg), as the header draws them.
    function spriteIcon(name) {
        var namespace = 'http://www.w3.org/2000/svg'
        var svg = document.createElementNS(namespace, 'svg')
        var use = document.createElementNS(namespace, 'use')
        var attributes = {
            class: 'ppx-login__support-icon',
            viewBox: '0 0 24 24',
            fill: 'none',
            stroke: 'currentColor',
            'stroke-width': '2',
            'stroke-linecap': 'round',
            'stroke-linejoin': 'round',
            'aria-hidden': 'true',
            focusable: 'false',
        }

        Object.keys(attributes).forEach(function (name) { svg.setAttribute(name, attributes[name]) })
        use.setAttribute('href', assetUrl('img/icons.svg') + '#' + name)
        svg.appendChild(use)

        return svg
    }

    function supportEntry(href, iconName, label, text, external) {
        var attributes = { class: 'ppx-login__support-item', href: href }

        if (external) {
            attributes.target = '_blank'
            attributes.rel = 'noopener noreferrer'
        }

        return element('a', attributes, [
            spriteIcon(iconName),
            element('span', { class: 'ppx-login__support-label' }, [label]),
            ' ',
            element('span', { class: 'ppx-login__support-value' }, [text]),
        ])
    }

    function buildSupportDialog() {
        var help = settings.help || {}
        var close = element('button', { type: 'button', class: 'ppx-login__support-close', 'aria-label': 'Close' }, ['×'])
        var done = element('button', { type: 'button', class: 'ppx-login__sso ppx-login__support-done' }, ['Close'])
        var entries = []

        if (help.phone) {
            entries.push(supportEntry(help.phoneUrl, 'phone', 'Call', help.phone))
        }

        if (help.email) {
            entries.push(supportEntry('mailto:' + help.email, 'mail', 'Email', help.email))
        }

        if (help.url) {
            entries.push(supportEntry(help.url, 'help', 'Online', 'Contact support', /^https:/i.test(help.url)))
        }

        var dialog = element('dialog', { class: 'ppx-login__support', 'aria-labelledby': 'ppx-support-title', 'aria-describedby': 'ppx-support-text' }, [
            close,
            element('h2', { id: 'ppx-support-title', class: 'ppx-login__support-title' }, ['Need help?']),
            element('p', { id: 'ppx-support-text', class: 'ppx-login__support-text' }, [
                'The ProPerX membership team is glad to help with signing in, your password or two-factor authentication.',
            ]),
            element('div', { class: 'ppx-login__support-list' }, entries),
            done,
        ])

        close.addEventListener('click', function () { dialog.close() })
        done.addEventListener('click', function () { dialog.close() })
        // A click on the backdrop lands on the dialog element itself, not on its content.
        dialog.addEventListener('click', function (event) {
            if (event.target === dialog) {
                dialog.close()
            }
        })

        document.body.appendChild(dialog)

        return dialog
    }

    function openSupport() {
        supportDialog = supportDialog && supportDialog.isConnected ? supportDialog : buildSupportDialog()

        if (typeof supportDialog.showModal !== 'function') {
            // A browser without <dialog>: the same information, as a notice.
            notice('Call ' + settings.help.phone + ' or email ' + settings.help.email + '.')

            return
        }

        if (!supportDialog.open) {
            supportDialog.showModal()
        }
    }

    function helpLine() {
        return h('p', { class: 'ppx-login__help' }, [
            'Need help? ',
            h('button', {
                type: 'button',
                class: 'ppx-login__link ppx-login__link--plain ppx-login__link--button',
                'aria-haspopup': 'dialog',
                onClick: openSupport,
            }, 'Contact support'),
        ])
    }

    // On the code page, for someone who also has a passkey or emailed codes: the portal's own
    // second step (App\Http\Controllers\Security\SignInVerificationController).
    function otherWays() {
        return settings.otherWaysUrl
            ? h('p', { class: 'ppx-login__back' }, [
                h('a', { href: settings.otherWaysUrl, class: 'ppx-login__link ppx-login__link--plain' }, 'Sign in another way'),
            ])
            : null
    }

    // Signing in with a passkey (public/portal/passkey.js): one step instead of the password and
    // a code. The portal's own routes, given by App\Providers\NovaServiceProvider; a browser
    // without passkeys gets no button. vm.passkey is added to the page's data by restyle().
    function passkeyButton(vm) {
        var passkeys = window.PpxPasskey

        if (!passkeys || !passkeys.supported || !settings.passkey) {
            return []
        }

        return [
            h('button', {
                type: 'button',
                class: 'ppx-login__sso',
                disabled: vm.passkey.busy,
                'aria-busy': vm.passkey.busy ? 'true' : null,
                'aria-describedby': vm.passkey.error ? 'passkey-error' : null,
                onClick: function () {
                    vm.passkey.busy = true
                    vm.passkey.error = ''

                    passkeys.signIn(settings.passkey).then(function (data) {
                        window.location.assign(data.redirect)
                    }).catch(function (problem) {
                        vm.passkey.busy = false
                        vm.passkey.error = passkeys.message(problem, false)
                    })
                },
            }, [icon('ppx-login__icon', ICONS.key), h('span', vm.passkey.busy ? 'Waiting for your device…' : 'Sign in with a passkey')]),
            vm.passkey.error ? h('p', { id: 'passkey-error', class: 'ppx-login__error', role: 'alert' }, vm.passkey.error) : null,
        ]
    }

    // Placeholder: SSO with external identity providers is out of scope for now.
    function ssoButton(vm) {
        return [
            h('div', { class: 'ppx-login__divider' }, [h('span', vm.__('or'))]),
        ].concat(passkeyButton(vm)).concat([
            h('button', {
                type: 'button',
                class: 'ppx-login__sso',
                onClick: function () { notice('Single sign-on is not available yet. Please sign in with your email and password.') },
            }, [icon('ppx-login__icon', ICONS.device), h('span', vm.__('Sign in with SSO'))]),
        ])
    }

    // Bound to Nova's own "remember" field; the portal ignores it (DisableRememberMe:
    // sessions are owned by the platform), so it is visual for now.
    function rememberCheckbox(vm) {
        return h('label', { class: 'ppx-login__remember' }, [
            h('input', {
                type: 'checkbox',
                class: 'ppx-login__checkbox',
                name: 'remember',
                checked: vm.form.remember,
                onChange: function (event) { vm.form.remember = event.target.checked },
            }),
            h('span', vm.__('Keep me signed in')),
        ])
    }

    // One labelled input bound to vm.form[field.name]. Password inputs get the reveal
    // button; vm.revealed[field.id] says whether the value is shown.
    function inputField(vm, field) {
        var error = errorFor(vm, field.name)
        var errorId = field.id + '-error'
        var isPassword = field.type === 'password'
        var shown = isPassword && !!vm.revealed[field.id]

        var input = h('input', {
            id: field.id,
            class: ['ppx-login__input', error && 'is-invalid'],
            type: shown ? 'text' : field.type,
            name: field.name,
            value: vm.form[field.name],
            onInput: function (event) { vm.form[field.name] = event.target.value },
            autofocus: field.autofocus ? '' : null,
            autocomplete: field.autocomplete,
            inputmode: field.inputmode || null,
            ref: field.ref || null,
            required: true,
            'aria-invalid': error ? 'true' : null,
            'aria-describedby': [error ? errorId : null, field.hint ? field.id + '-hint' : null].filter(Boolean).join(' ') || null,
        })

        var label = h('label', { class: 'ppx-login__label', for: field.id }, field.label)
        var hint = field.hint ? h('p', { id: field.id + '-hint', class: 'ppx-login__hint' }, field.hint) : null

        return h('div', { class: 'ppx-login__field' }, [
            field.aside ? h('div', { class: 'ppx-login__label-row' }, [label, field.aside]) : label,
            isPassword
                ? h('div', { class: 'ppx-login__password' }, [
                    input,
                    h('button', {
                        type: 'button',
                        class: 'ppx-login__reveal',
                        'aria-controls': field.id,
                        'aria-pressed': shown ? 'true' : 'false',
                        'aria-label': vm.__('Show password'),
                        onClick: function () { vm.revealed[field.id] = !shown },
                    }, [revealIcon(shown)]),
                ])
                : input,
            hint,
            errorText(errorId, error),
        ])
    }

    function submitButton(vm, text, busyText) {
        return h('button', {
            type: 'submit',
            class: 'ppx-login__submit',
            disabled: vm.form.processing,
            'aria-busy': vm.form.processing ? 'true' : null,
        }, vm.form.processing ? busyText : text)
    }

    function card(vm, title, subtitle, fields, after) {
        return h('div', { class: 'ppx-login__card' }, [
            h(Vue.resolveComponent('Head'), { title: title }),

            h('h1', { class: 'ppx-login__title' }, title),
            h('p', { class: 'ppx-login__subtitle' }, subtitle),

            h('form', {
                class: 'ppx-login__form',
                onSubmit: function (event) {
                    event.preventDefault()
                    vm.attempt()
                },
            }, fields),
        ].concat(after))
    }

    // Adds the reveal state to a page's data and swaps its markup and layout.
    function restyle(page, render) {
        var data = page.data

        page.data = function (instance) {
            return Object.assign(data.call(this, instance), { revealed: {}, passkey: { busy: false, error: '' } })
        }

        page.render = render
        page.layout = Layout
        page.__properx = true
    }

    function fits(page) {
        return page && !page.__properx && typeof page.data === 'function'
            && page.methods && typeof page.methods.attempt === 'function'
    }

    // Sign in (Nova.Login): Nova's data, attempt() and computed properties.
    var login = Nova.pages['Nova.Login']

    if (fits(login)) {
        restyle(login, function () {
            var vm = this

            return card(vm, vm.__('Sign in'), vm.__('Enter your credentials to access your account.'), [
                inputField(vm, {
                    id: 'username',
                    name: vm.username,
                    type: vm.usernameInputType,
                    label: vm.__(vm.username === vm.email ? 'Email address' : 'Username'),
                    autocomplete: 'username',
                    autofocus: true,
                }),
                inputField(vm, {
                    id: 'password',
                    name: 'password',
                    type: 'password',
                    label: vm.__('Password'),
                    autocomplete: 'current-password',
                    aside: forgotPasswordLink(vm),
                }),
                rememberCheckbox(vm),
                submitButton(vm, vm.__('Sign in'), vm.__('Signing in…')),
            ], ssoButton(vm).concat([helpLine()]))
        })
    }

    // Forgot password (Nova.ForgotPassword): Nova's form and attempt() (sends the link).
    var forgot = Nova.pages['Nova.ForgotPassword']

    if (fits(forgot)) {
        restyle(forgot, function () {
            var vm = this

            return card(vm, vm.__('Forgot your password?'),
                vm.__('Enter your email address and we will send you a link to reset your password.'), [
                    inputField(vm, {
                        id: 'email',
                        name: 'email',
                        type: 'email',
                        label: vm.__('Email address'),
                        autocomplete: 'email',
                        autofocus: true,
                    }),
                    submitButton(vm, vm.__('Send Password Reset Link'), vm.__('Sending…')),
                ], [backToSignIn(vm), helpLine()])
        })
    }

    // Code at sign-in (Nova.TwoFactorChallenge): Nova's data, attempt() and toggleRecovery().
    // The refs are the ones Nova's watcher focuses when switching between the two fields.
    var challenge = Nova.pages['Nova.TwoFactorChallenge']

    if (fits(challenge)) {
        restyle(challenge, function () {
            var vm = this

            return card(vm, vm.__('Two-factor Confirmation'), vm.recovery
                ? 'Enter one of the recovery codes you saved.'
                : 'Enter the 6-digit code from your authenticator app.', [
                vm.recovery
                    ? inputField(vm, {
                        id: 'recovery_code',
                        name: 'recovery_code',
                        type: 'text',
                        label: vm.__('Recovery Code'),
                        autocomplete: 'one-time-code',
                        autofocus: true,
                        ref: 'recoveryCodeInput',
                    })
                    : inputField(vm, {
                        id: 'code',
                        name: 'code',
                        type: 'text',
                        label: vm.__('Code'),
                        inputmode: 'numeric',
                        autocomplete: 'one-time-code',
                        autofocus: true,
                        ref: 'codeInput',
                    }),
                h('button', {
                    type: 'button',
                    class: 'ppx-login__switch',
                    onClick: function () { vm.toggleRecovery() },
                }, vm.__(vm.recovery ? 'Use an authentication code' : 'Use a recovery code')),
                submitButton(vm, 'Sign in', 'Signing in…'),
            ], [otherWays(), backToSignIn(vm), helpLine()])
        })
    }

    // Reset password (Nova.ResetPassword, the link from the email). Nova builds it with
    // <script setup>, so its form and attempt() are closed over and cannot be reused:
    // they are restated here exactly as in Nova 5 ResetPassword.vue. Recheck after Nova
    // upgrades; the guard keeps the stock page if the component changes shape.
    var reset = Nova.pages['Nova.ResetPassword']

    if (reset && !reset.__properx && typeof reset.setup === 'function' && reset.props && reset.props.token
        && String(reset.setup).indexOf('/password/reset') !== -1) {
        delete reset.setup

        reset.data = function () {
            return {
                form: Nova.form({
                    email: this.email,
                    password: '',
                    password_confirmation: '',
                    token: this.token,
                }),
            }
        }

        reset.methods = {
            attempt: async function () {
                var result = await this.form.post(Nova.url('/password/reset'))
                var redirect = { url: Nova.url('/'), remote: true }

                Nova.$toasted.show(result.message, {
                    action: { onClick: function () { Nova.visit(redirect) }, text: this.__('Reload') },
                    duration: null,
                    type: 'success',
                })

                setTimeout(function () { Nova.visit(redirect) }, 5000)
            },
        }

        restyle(reset, function () {
            var vm = this

            return card(vm, vm.__('Reset Password'), vm.__('Choose a new password for your account.'), [
                inputField(vm, {
                    id: 'email',
                    name: 'email',
                    type: 'email',
                    label: vm.__('Email address'),
                    hint: 'Enter the email address this message was sent to',
                    autocomplete: 'username',
                    autofocus: true,
                }),
                inputField(vm, {
                    id: 'password',
                    name: 'password',
                    type: 'password',
                    label: vm.__('Password'),
                    autocomplete: 'new-password',
                }),
                inputField(vm, {
                    id: 'password_confirmation',
                    name: 'password_confirmation',
                    type: 'password',
                    label: vm.__('Confirm Password'),
                    autocomplete: 'new-password',
                }),
                submitButton(vm, vm.__('Reset Password'), vm.__('Saving…')),
            ], [backToSignIn(vm), helpLine()])
        })
    }
})()
