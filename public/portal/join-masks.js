/*
 * Input masks of the portal's forms: fields marked data-jv2-mask are tidied as they are typed or pasted,
 * before Livewire or the form reads them. Loaded once by each layout: the agency enrollment (join/layout,
 * join/layout-v2; also the invitation and set-up pages), the member area (x-member.layout: profile, agency
 * profile, Add people) and the partner area (x-partner.layout). Not Nova. x-ppx.form-row takes mask="…".
 *
 *   phone    (512) 555-0142; a pasted +1, dots, dashes or brackets are reformatted
 *   zip      5 digits
 *   npn      digits only, up to 10
 *   fein     12-3456789
 *   website  https:// added when the field is left without a scheme
 *   email    trimmed and in lower case when the field is left
 *
 * Only what the person sees changes: the server keeps its own rules and normalisation (App\Rules\UsPhone,
 * the forms' normalize()), so the page works the same without this script. DOM APIs only (CSP).
 */
(function () {
    var LIMITS = { phone: 10, zip: 5, npn: 10, fein: 9 }

    function kind(element) {
        return element instanceof HTMLInputElement ? element.getAttribute('data-jv2-mask') : null
    }

    function digitsOf(text, mask) {
        var digits = String(text || '').replace(/\D/g, '')

        // A country code before a US number: +1 512 555 0142, 1-512-555-0142.
        if (mask === 'phone' && digits.charAt(0) === '1') {
            digits = digits.slice(1)
        }

        return digits.slice(0, LIMITS[mask])
    }

    function format(digits, mask) {
        if (mask === 'phone') {
            if (digits === '') {
                return ''
            }

            if (digits.length <= 3) {
                return '(' + digits
            }

            if (digits.length <= 6) {
                return '(' + digits.slice(0, 3) + ') ' + digits.slice(3)
            }

            return '(' + digits.slice(0, 3) + ') ' + digits.slice(3, 6) + '-' + digits.slice(6)
        }

        if (mask === 'fein') {
            return digits.length > 2 ? digits.slice(0, 2) + '-' + digits.slice(2) : digits
        }

        return digits
    }

    // Email and URL fields have no caret position to keep.
    function caretOf(element) {
        try {
            return element.selectionStart
        } catch (e) {
            return null
        }
    }

    // The caret stays after the same number of digits.
    function placeCaret(element, digitsBefore) {
        var value = element.value
        var position = 0
        var seen = 0

        while (position < value.length && seen < digitsBefore) {
            if (/\d/.test(value.charAt(position))) {
                seen++
            }

            position++
        }

        try {
            element.setSelectionRange(position, position)
        } catch (e) {
            // Not a text field.
        }
    }

    function apply(element, mask, raw) {
        var caret = caretOf(element)
        var before = caret === null ? null : digitsOf(raw.slice(0, caret), mask === 'phone' ? 'npn' : mask).length
        var digits = digitsOf(raw, mask)
        var value = format(digits, mask)

        // A leading country code dropped from the digits before the caret too.
        if (before !== null && mask === 'phone' && String(raw).replace(/\D/g, '').charAt(0) === '1') {
            before = Math.max(0, before - 1)
        }

        if (element.value !== value) {
            element.value = value
        }

        if (before !== null && document.activeElement === element) {
            placeCaret(element, Math.min(before, digits.length))
        }
    }

    function changed(element) {
        element.dispatchEvent(new Event('input', { bubbles: true }))
    }

    // Typing: tidied in the capture phase, so Livewire's wire:model reads the tidy value.
    document.addEventListener('input', function (event) {
        var element = event.target
        var mask = kind(element)

        if (mask && LIMITS[mask] !== undefined) {
            apply(element, mask, element.value)
        }
    }, true)

    // Backspace just after a bracket, space or dash removes the digit before it.
    document.addEventListener('beforeinput', function (event) {
        var element = event.target
        var mask = kind(element)
        var caret = caretOf(element)

        if (!mask || LIMITS[mask] === undefined || event.inputType !== 'deleteContentBackward'
            || caret === null || caret !== element.selectionEnd || caret === 0 || /\d/.test(element.value.charAt(caret - 1))) {
            return
        }

        var position = caret - 1

        while (position > 0 && !/\d/.test(element.value.charAt(position - 1))) {
            position--
        }

        if (position === 0) {
            return
        }

        event.preventDefault()

        var raw = element.value.slice(0, position - 1) + element.value.slice(caret)
        var digitsBefore = element.value.slice(0, position - 1).replace(/\D/g, '').length

        element.value = format(digitsOf(raw, mask === 'phone' ? 'npn' : mask), mask)
        placeCaret(element, digitsBefore)
        changed(element)
    }, true)

    // Pasting: the whole text is read, so maxlength cannot cut a "+1 (512) 555-0142" short.
    document.addEventListener('paste', function (event) {
        var element = event.target
        var mask = kind(element)

        if (!mask || LIMITS[mask] === undefined || !event.clipboardData) {
            return
        }

        var text = event.clipboardData.getData('text')
        var caret = caretOf(element)
        var start = caret === null ? element.value.length : caret
        var end = caret === null ? element.value.length : element.selectionEnd

        event.preventDefault()
        element.value = format(digitsOf(element.value.slice(0, start) + text + element.value.slice(end), mask), mask)
        placeCaret(element, digitsOf(element.value.slice(0, start) + text, mask).length)
        changed(element)
    }, true)

    // Leaving the field: website and email.
    document.addEventListener('focusout', function (event) {
        var element = event.target
        var mask = kind(element)
        var value = element instanceof HTMLInputElement ? element.value : ''
        var tidy = value

        if (mask === 'website') {
            tidy = value.trim()

            if (tidy !== '' && !/^[a-z][a-z0-9+.-]*:\/\//i.test(tidy)) {
                tidy = 'https://' + tidy
            }
        } else if (mask === 'email') {
            tidy = value.trim().toLowerCase()
        }

        if (mask && tidy !== value) {
            element.value = tidy
            changed(element)
        }
    }, true)
})()
