/*
 * Partner area: "Copy" buttons of the share kit. A button names the element to copy in
 * data-ppx-copy (a textarea's value or an element's text); the outcome is announced in the
 * [data-ppx-copy-status] live region and shown on the button for a moment. Loaded with the CSP nonce.
 */
(function () {
    'use strict';

    function textOf(element) {
        return 'value' in element ? element.value : element.textContent.trim();
    }

    function legacyCopy(element, text) {
        var field = 'value' in element ? element : document.createElement('textarea');

        if (field !== element) {
            field.value = text;
            field.setAttribute('readonly', '');
            field.style.position = 'fixed';
            field.style.opacity = '0';
            document.body.appendChild(field);
        }

        field.focus();
        field.select();

        var copied = false;

        try {
            copied = document.execCommand('copy');
        } catch (error) {
            copied = false;
        }

        if (field !== element) {
            document.body.removeChild(field);
        }

        return copied;
    }

    function report(button, copied) {
        var status = document.querySelector('[data-ppx-copy-status]');
        var label = button.firstChild;
        var original = button.getAttribute('data-ppx-copy-label') || (label ? label.textContent : '');

        button.setAttribute('data-ppx-copy-label', original);

        if (label) {
            label.textContent = copied ? 'Copied' : 'Select and copy';
        }

        if (status) {
            status.textContent = copied ? 'Copied to the clipboard.' : 'Copying is not available. Select the text and copy it.';
        }

        window.setTimeout(function () {
            if (label) {
                label.textContent = original;
            }
        }, 2500);
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest ? event.target.closest('[data-ppx-copy]') : null;

        if (!button) {
            return;
        }

        var element = document.getElementById(button.getAttribute('data-ppx-copy'));

        if (!element) {
            return;
        }

        var text = textOf(element);

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(function () {
                report(button, true);
            }, function () {
                report(button, legacyCopy(element, text));
            });
        } else {
            report(button, legacyCopy(element, text));
        }
    });
})();
