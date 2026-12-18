/*
 * The agency enrollment (/join/agency) when a request does not get through: the connection dropped, the
 * phone was asleep, or the server was busy. Livewire says nothing then, so the page looked as if Continue
 * did nothing. This shows #join-connection (both layouts); the next request that works hides it.
 * An expired page (419) keeps Livewire's own question. DOM APIs only (CSP).
 */
(function () {
    var SLOW_AFTER = 10000

    var TEXT = {
        failed: 'We couldn\'t reach the server. Your answers are still on this page. Check your connection, then try again.',
        busy: 'Something went wrong on our side. Your answers are still on this page. Wait a moment, then try again.',
        // After Pay the payment may have gone through: a reloaded page knows (Wizard::mount).
        paying: 'We couldn\'t reach the server. Check your connection, then reload this page before you pay again. It shows whether your payment went through.',
        slow: 'This is taking longer than usual. Please keep this page open.'
    }

    function show(text) {
        var notice = document.getElementById('join-connection')

        if (notice) {
            notice.textContent = text
            notice.hidden = false
        }
    }

    function failed(text) {
        show(document.querySelector('[data-join-pay], [data-join-pay-review]') ? TEXT.paying : text)
    }

    function hide() {
        var notice = document.getElementById('join-connection')

        if (notice) {
            notice.hidden = true
            notice.textContent = ''
        }
    }

    document.addEventListener('livewire:init', function () {
        window.Livewire.interceptRequest(function (on) {
            var timer = null

            on.onSend(function () {
                timer = setTimeout(function () {
                    show(TEXT.slow)
                }, SLOW_AFTER)
            })

            on.onSuccess(hide)

            on.onFailure(function () {
                failed(TEXT.failed)
            })

            on.onError(function (error) {
                var status = error.response.status

                if (status === 429 || status >= 500) {
                    error.preventDefault()
                    failed(TEXT.busy)
                } else {
                    hide()
                }
            })

            on.onCancel(function () {
                clearTimeout(timer)
            })

            on.onFinish(function () {
                clearTimeout(timer)
            })
        })
    })
})()
