/*
 * Passkeys in the browser (WebAuthn): creating one on the two-factor setup page and signing in
 * with one. The server side is laravel/passkeys: it hands out the options (with a one-time
 * challenge kept in the session) and checks what the device answers. Binary values travel as
 * base64url text. DOM and fetch only (CSP: no inline script, same-origin requests).
 *
 * window.PpxPasskey = { supported, register(urls, name), signIn(urls), message(error) }
 * Loaded by the setup pages (components/security/setup-layout.blade.php) and the sign-in page
 * (vendor/nova/partials/meta.blade.php, used by login-page.js).
 */
(function () {
    var supported = !!(window.PublicKeyCredential && navigator.credentials
        && navigator.credentials.create && navigator.credentials.get)

    function toBytes(text) {
        var base64 = text.replace(/-/g, '+').replace(/_/g, '/')
        var binary = atob(base64 + '==='.slice((base64.length + 3) % 4))
        var bytes = new Uint8Array(binary.length)

        for (var i = 0; i < binary.length; i++) {
            bytes[i] = binary.charCodeAt(i)
        }

        return bytes.buffer
    }

    function toText(buffer) {
        var bytes = new Uint8Array(buffer)
        var binary = ''

        for (var i = 0; i < bytes.length; i++) {
            binary += String.fromCharCode(bytes[i])
        }

        return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '')
    }

    function withIds(list) {
        return (list || []).map(function (item) {
            return Object.assign({}, item, { id: toBytes(item.id) })
        })
    }

    function creationOptions(json) {
        return Object.assign({}, json, {
            challenge: toBytes(json.challenge),
            user: Object.assign({}, json.user, { id: toBytes(json.user.id) }),
            excludeCredentials: withIds(json.excludeCredentials),
        })
    }

    function requestOptions(json) {
        return Object.assign({}, json, {
            challenge: toBytes(json.challenge),
            allowCredentials: withIds(json.allowCredentials),
        })
    }

    // The same shape as PublicKeyCredential.toJSON(), which older browsers lack.
    function credentialJson(credential) {
        var response = credential.response
        var json = {
            id: credential.id,
            rawId: toText(credential.rawId),
            type: credential.type,
            authenticatorAttachment: credential.authenticatorAttachment || undefined,
            clientExtensionResults: credential.getClientExtensionResults ? credential.getClientExtensionResults() : {},
            response: { clientDataJSON: toText(response.clientDataJSON) },
        }

        if (response.attestationObject) {
            json.response.attestationObject = toText(response.attestationObject)
            json.response.transports = response.getTransports ? response.getTransports() : []
        } else {
            json.response.authenticatorData = toText(response.authenticatorData)
            json.response.signature = toText(response.signature)
            json.response.userHandle = response.userHandle ? toText(response.userHandle) : undefined
        }

        return json
    }

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]')

        return meta ? meta.getAttribute('content') : ''
    }

    // Resolves with the JSON body; rejects with an Error carrying the server's message
    // (validation errors under "credential" or "name") and, when given, where to go.
    function request(url, method, body) {
        return fetch(url, {
            method: method,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: body ? JSON.stringify(body) : undefined,
        }).then(function (response) {
            return response.json().catch(function () { return {} }).then(function (data) {
                if (response.ok) {
                    return data
                }

                var errors = data.errors || {}
                var first = (errors.credential || errors.name || [])[0]
                var error = new Error(first || data.message || '')

                error.name = 'ServerError'
                error.status = response.status
                error.redirect = data.redirect

                throw error
            })
        })
    }

    function register(urls, name) {
        return request(urls.options, 'POST').then(function (data) {
            return navigator.credentials.create({ publicKey: creationOptions(data.options) })
        }).then(function (credential) {
            return request(urls.store, 'POST', { name: name, credential: credentialJson(credential) })
        })
    }

    function signIn(urls) {
        return request(urls.options, 'GET').then(function (data) {
            return navigator.credentials.get({ publicKey: requestOptions(data.options) })
        }).then(function (credential) {
            return request(urls.login, 'POST', { credential: credentialJson(credential) })
        })
    }

    // What to tell the person. The browser gives the same NotAllowedError for "cancelled",
    // "timed out" and "no passkey here", so the message covers all three.
    function message(error, creating) {
        if (error && error.name === 'ServerError') {
            if (error.status === 429) {
                return 'Too many attempts. Wait a minute and try again.'
            }

            if (error.status === 419) {
                return 'This page has been open too long. Reload it and try again.'
            }

            return error.message || 'Something went wrong. Try again.'
        }

        if (error && error.name === 'InvalidStateError') {
            return 'This device already has a passkey for your account. Use it to sign in, or create one on another device.'
        }

        if (error && error.name === 'SecurityError') {
            return 'Passkeys work only on the real ProPerX Alliance address, over a secure connection. Check the address bar.'
        }

        return creating
            ? 'No passkey was created: the request was cancelled or timed out. Nothing has changed; try again when you are ready.'
            : 'The passkey sign-in was cancelled, timed out, or this device has no passkey for the portal. Try again, or sign in another way.'
    }

    window.PpxPasskey = { supported: supported, register: register, signIn: signIn, message: message }
})()
