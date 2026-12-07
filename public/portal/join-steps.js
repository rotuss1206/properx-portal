/*
 * Focus for keyboard and screen reader users in the agency enrollment's new look (/join/agency,
 * AGENCY_WIZARD_V2): Livewire swaps the screen without loading a page, so
 *   - a new screen (Continue, Back, the progress bar, Edit, the confirmation) puts the focus on its heading,
 *     which a screen reader then reads, and scrolls to the top;
 *   - Continue that ends in errors puts the focus on the first field with an error (the summary above is
 *     announced as an alert; each field names its error through aria-describedby).
 * Focus the page asked for itself (join-focus) is left alone. DOM APIs only (CSP).
 */
(function () {
    var lastScreen = null
    var submitted = false
    var submittedAt = 0
    var scheduled = false

    function screenKey() {
        var screen = document.querySelector('.jv2-screen')
        var heading = document.querySelector('.jv2-main h1, main h1')

        return screen ? screen.getAttribute('wire:key') : (heading ? 'page:' + heading.textContent.trim() : null)
    }

    function focusIsFree() {
        var active = document.activeElement

        return !active || active === document.body || !document.contains(active) || active.matches('.jv2-actions button[type=submit], [data-join-pay]')
    }

    function check() {
        scheduled = false

        var key = screenKey()

        if (key !== lastScreen) {
            var first = lastScreen === null

            lastScreen = key
            submitted = false

            if (!first) {
                var heading = document.querySelector('.jv2-screen h1, .jv2-main h1, main h1')

                window.scrollTo(0, 0)

                if (heading && focusIsFree()) {
                    heading.setAttribute('tabindex', '-1')
                    heading.focus({ preventScroll: true })
                }
            }

            return
        }

        if (submitted && Date.now() - submittedAt < 10000) {
            var invalid = document.querySelector('.jv2-screen [aria-invalid="true"]')

            if (invalid) {
                submitted = false

                if (focusIsFree()) {
                    invalid.focus()
                }
            }
        }
    }

    function schedule() {
        if (!scheduled) {
            scheduled = true
            // After Livewire's own focus requests (join-focus runs in the next frame too).
            requestAnimationFrame(function () {
                requestAnimationFrame(check)
            })
        }
    }

    document.addEventListener('submit', function (event) {
        if (event.target instanceof Element && event.target.closest('.jv2-screen')) {
            submitted = true
            submittedAt = Date.now()
        }
    }, true)

    document.addEventListener('DOMContentLoaded', function () {
        lastScreen = screenKey()
        new MutationObserver(schedule).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['aria-invalid', 'wire:key'] })
    })
})()
