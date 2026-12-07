/*
 * The agency enrollment's payment in the new look (/join/agency, screen 6, decision D3;
 * resources/views/livewire/agency-registration-v2/steps/6.blade.php). The V1 page keeps join-payment.js.
 *
 * Card or Bank account (ACH) is chosen above the fields; Stripe's Payment Element then shows only that kind.
 * A card is read as soon as its details are complete: elements.submit() and stripe.createConfirmationToken(),
 * then Wizard::preparePayment(token, detecting = true), where the server reads the card's funding and puts the
 * surcharge (credit cards only) into the "Due today" card and the Pay button. Nothing is charged until Pay.
 *
 * One Pay button:
 *   - the fields are read again (a fresh confirmation token, never an earlier reading); if the total is not
 *     the one the button showed (a credit card read for the first time), the person sees the new total on the
 *     button and presses Pay again;
 *   - then Wizard::startPayment creates the subscription and stripe.confirmPayment() confirms it with the
 *     confirmation token (3D Secure in Stripe's own window); the result goes back to the wizard
 *     (finishPayment / paymentFailed), which checks it with Stripe.
 * No amounts are decided here. DOM APIs only (CSP: no inline handlers, no eval).
 */
(function () {
    var stripe = null
    var elements = null
    var mounted = null
    var method = null
    var busy = false
    var complete = false
    var detectTimer = null
    var detectRun = 0

    function component(element) {
        var root = element && element.closest('[wire\\:id]')

        return root && window.Livewire ? window.Livewire.find(root.getAttribute('wire:id')) : null
    }

    function container() {
        return document.querySelector('[data-join-payment]')
    }

    function payButton() {
        return document.querySelector('[data-join-pay]')
    }

    function chosenMethod() {
        var checked = document.querySelector('[data-join-pay-with]:checked')

        return checked && checked.value === 'us_bank_account' ? 'us_bank_account' : 'card'
    }

    function showError(text) {
        var element = document.querySelector('[data-join-payment-error]')

        if (element) {
            element.textContent = text || ''
            element.hidden = !text
        }
    }

    // "Processing payment" (Figma 8:658): the button turns into a spinner and the page waits.
    function setBusy(on, text) {
        busy = on

        var review = document.querySelector('[data-join-review]')
        var button = payButton()
        var status = document.querySelector('[data-join-payment-busy]')

        if (review) {
            review.classList.toggle('is-processing', on)
        }

        if (button) {
            var label = button.querySelector('.jv2-pay-label')

            button.classList.toggle('is-busy', on)
            button.setAttribute('aria-busy', on ? 'true' : 'false')
            button.disabled = on || button.hasAttribute('aria-describedby') && button.getAttribute('aria-describedby') === 'pay-blocked'

            if (label) {
                label.textContent = on ? 'Processing payment' : label.getAttribute('data-label')
            }
        }

        if (status) {
            status.textContent = on ? (text || 'This can take a few seconds. Please don\'t close this page.') : ''
            status.hidden = !on
        }
    }

    // Livewire redraws the button and the page from the server after every call; while paying they stay busy.
    function stillBusy(value) {
        if (busy) {
            setBusy(true)
        }

        return value
    }

    function mount(element) {
        var wanted = chosenMethod()

        if (!window.Stripe || (mounted === element && method === wanted)) {
            return
        }

        if (mounted === element && elements) {
            // Card <-> bank account: a new set of fields for the other kind.
            var old = elements.getElement('payment')

            if (old) {
                old.destroy()
            }
        }

        stripe = stripe || window.Stripe(element.getAttribute('data-key'))
        elements = stripe.elements({
            mode: 'subscription',
            amount: parseInt(element.getAttribute('data-amount'), 10),
            currency: element.getAttribute('data-currency'),
            paymentMethodTypes: [wanted],
            appearance: {
                theme: 'stripe',
                variables: {
                    colorPrimary: '#163c6d',
                    colorText: '#0e0f12',
                    colorTextSecondary: '#5b6472',
                    colorDanger: '#c0392b',
                    borderRadius: '10px',
                    fontFamily: 'Geist, ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif',
                    fontSizeBase: '15px',
                },
                rules: {
                    '.Label': { color: '#163c6d', fontWeight: '600' },
                    '.Input': { border: '1px solid rgba(91, 100, 114, .5)', boxShadow: 'none' },
                    '.Input:focus': { borderColor: '#163c6d', boxShadow: '0 0 0 3px rgba(20, 104, 177, .25)' },
                },
            },
        })

        var payment = elements.create('payment', {
            // The name in the mandate text ("you authorize … to charge you"), whatever the Stripe account is called.
            business: { name: element.getAttribute('data-business') || 'ProPerX Alliance' },
            // No Stripe Link, as on properx.org's application form.
            wallets: { link: 'never' },
            // Members are US agencies; Stripe would otherwise guess the country from the visitor's IP.
            defaultValues: { billingDetails: { address: { country: 'US' } } },
        })

        payment.mount(element)
        payment.on('change', function (event) {
            showError('')
            complete = !!event.complete

            if (busy) {
                return
            }

            var wire = component(element)
            var button = payButton()

            // Changed after the details were read: what was read may no longer be right.
            if (wire && button && button.getAttribute('data-ready') === '1') {
                wire.call('clearPaymentPreview')
            }

            // A complete card is read at once, so the surcharge shows before Pay (D3).
            clearTimeout(detectTimer)

            if (complete && method === 'card') {
                detectTimer = setTimeout(detect, 500)
            }
        })

        mounted = element
        method = wanted
        complete = false
    }

    // The confirmation token for what is in the fields now (Stripe.js shows its own field errors).
    function token() {
        var element = container()

        return elements.submit().then(function (submitted) {
            if (submitted.error) {
                throw submitted.error
            }

            return stripe.createConfirmationToken({ elements: elements, params: { return_url: element.getAttribute('data-return-url') } })
        }).then(function (result) {
            if (result.error) {
                throw result.error
            }

            return result.confirmationToken.id
        })
    }

    function detect() {
        var element = container()
        var wire = component(element)
        var run = ++detectRun

        if (!element || !wire || !elements || busy || !complete) {
            return
        }

        token().then(function (id) {
            // The fields changed meanwhile: the next reading counts.
            if (run === detectRun && !busy) {
                return wire.call('preparePayment', id, true)
            }

            return null
        }).catch(function () {
            // Stripe.js shows what is wrong in the fields; Pay reads them again.
        })
    }

    function pay(button) {
        var wire = component(button)
        var shown = button.getAttribute('data-total')

        if (!wire || !stripe || !elements) {
            return
        }

        clearTimeout(detectTimer)
        detectRun++
        setBusy(true)
        showError('')

        // Always what is in the fields now, never an earlier reading: the server reads it again and pays only
        // the total the button showed.
        var ready = token().then(function (id) {
            return wire.call('preparePayment', id, false)
        }).then(stillBusy).then(function () {
            var now = payButton()

            // Not read (a consent missing, a message shown), or the total changed (a credit card the early
            // reading missed): the person sees the new total on the button first and presses Pay again.
            return !!now && now.getAttribute('data-ready') === '1' && now.getAttribute('data-total') === shown
        })

        ready.then(function (go) {
            if (!go) {
                return null
            }

            return wire.call('startPayment').then(stillBusy).then(function (started) {
                if (!started) {
                    return null
                }

                return stripe.confirmPayment({
                    clientSecret: started.clientSecret,
                    confirmParams: { confirmation_token: started.confirmationToken, return_url: started.returnUrl },
                    redirect: 'if_required',
                }).then(function (result) {
                    if (result.error) {
                        return wire.call('paymentFailed', result.error.code || result.error.type || '', result.error.decline_code || '')
                    }

                    return wire.call('finishPayment', result.paymentIntent.id)
                })
            })
        }).catch(function (error) {
            showError(error && error.message ? error.message : 'The payment could not be completed. Nothing was charged twice; please try again.')
        }).finally(function () {
            setBusy(false)

            // Not paid (declined, 3D Secure canceled): the card still in the fields is read again, so its
            // surcharge shows before the next Pay.
            if (container() && complete && method === 'card') {
                detectTimer = setTimeout(detect, 300)
            }
        })
    }

    document.addEventListener('click', function (event) {
        var target = event.target instanceof Element ? event.target : null
        var button = target ? target.closest('[data-join-pay]') : null

        if (button && !busy && !button.disabled) {
            event.preventDefault()
            pay(button)
        }
    })

    // The fields follow the page: they appear on screen 6, and follow the Card / Bank account choice.
    function check() {
        var element = container()

        if (element) {
            mount(element)
        } else {
            mounted = null
            method = null
        }
    }

    new MutationObserver(check).observe(document.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ['checked'] })
    document.addEventListener('change', function (event) {
        if (event.target instanceof Element && event.target.matches('[data-join-pay-with]')) {
            check()
        }
    })
    document.addEventListener('DOMContentLoaded', check)
})()
