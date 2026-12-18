/*
 * Address suggestions in the agency enrollment's new look: a street address field marked
 * data-address-suggest (the URL to ask) shows matching US addresses while it is typed, and choosing one
 * fills street, city, state and ZIP. Arrow keys, Enter and Escape work; typing on without choosing is always
 * fine, and nothing is shown when the service does not answer. DOM APIs only (CSP).
 */
(function () {
    var WAIT = 250
    var MIN_LENGTH = 4

    var timer = null
    var request = null
    var items = []
    var active = -1
    var filling = false

    function field(target) {
        return target instanceof HTMLInputElement && target.hasAttribute('data-address-suggest') ? target : null
    }

    function listOf(input) {
        return document.getElementById(input.id + '-suggestions')
    }

    function announce(input, text) {
        var status = document.getElementById(input.id + '-suggestions-status')

        if (status) {
            status.textContent = text
        }
    }

    function stop() {
        clearTimeout(timer)

        if (request) {
            request.abort()
            request = null
        }
    }

    function close(input) {
        var list = listOf(input)

        stop()
        items = []
        active = -1
        input.setAttribute('aria-expanded', 'false')
        input.removeAttribute('aria-activedescendant')
        announce(input, '')

        if (list) {
            list.hidden = true
            list.textContent = ''
        }
    }

    function mark(input, index) {
        var options = listOf(input).children

        active = index

        for (var i = 0; i < options.length; i++) {
            options[i].setAttribute('aria-selected', i === index ? 'true' : 'false')
        }

        if (index >= 0) {
            input.setAttribute('aria-activedescendant', options[index].id)
            options[index].scrollIntoView({ block: 'nearest' })
        } else {
            input.removeAttribute('aria-activedescendant')
        }
    }

    function open(input, addresses) {
        var list = listOf(input)

        if (!list || document.activeElement !== input || addresses.length === 0) {
            close(input)

            return
        }

        items = addresses
        list.textContent = ''

        addresses.forEach(function (address, index) {
            var option = document.createElement('li')

            option.id = list.id + '-' + index
            option.className = 'jv2-suggestion'
            option.setAttribute('role', 'option')
            option.textContent = address.line1 + ', ' + address.city + ', ' + address.state + ' ' + address.zip
            list.appendChild(option)
        })

        list.style.top = (input.offsetTop + input.offsetHeight + 4) + 'px'
        list.hidden = false
        input.setAttribute('aria-expanded', 'true')
        mark(input, -1)
        announce(input, addresses.length + (addresses.length === 1 ? ' address' : ' addresses') + ' found. Use the arrow keys to choose one.')
    }

    function ask(input) {
        var script = document.querySelector('script[data-csrf]')
        var controller = new AbortController()

        request = controller

        fetch(input.getAttribute('data-address-suggest'), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': script ? script.getAttribute('data-csrf') : ''
            },
            body: JSON.stringify({ text: input.value.trim() }),
            signal: controller.signal
        }).then(function (response) {
            return response.ok ? response.json() : { addresses: [] }
        }).then(function (answer) {
            if (request === controller) {
                request = null
                open(input, answer.addresses || [])
            }
        }).catch(function () {
            // Aborted, or no connection: the address is simply typed.
        })
    }

    function fill(id, value) {
        var element = document.getElementById(id)

        if (element) {
            element.value = value
            // What Livewire's wire:model listens to: input for text fields, change for the state.
            element.dispatchEvent(new Event('input', { bubbles: true }))
            element.dispatchEvent(new Event('change', { bubbles: true }))
        }
    }

    function choose(input, index) {
        var address = items[index]
        var prefix = input.id.replace(/-line1$/, '')

        close(input)

        if (!address) {
            return
        }

        filling = true
        fill(input.id, address.line1)
        fill(prefix + '-city', address.city)
        fill(prefix + '-state', address.state)
        fill(prefix + '-zip', address.zip)
        filling = false

        var next = document.getElementById(prefix + '-line2')

        if (next) {
            next.focus()
        }
    }

    document.addEventListener('input', function (event) {
        var input = field(event.target)

        // Only typing or pasting asks, not a suggestion being filled in or the browser's autofill elsewhere.
        if (!input || filling || document.activeElement !== input) {
            return
        }

        stop()

        if (input.value.trim().length < MIN_LENGTH) {
            close(input)

            return
        }

        timer = setTimeout(function () {
            ask(input)
        }, WAIT)
    })

    document.addEventListener('keydown', function (event) {
        var input = field(event.target)

        if (!input || items.length === 0) {
            return
        }

        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            var step = event.key === 'ArrowDown' ? 1 : -1

            event.preventDefault()
            mark(input, active < 0 ? (step === 1 ? 0 : items.length - 1) : (active + step + items.length) % items.length)
        } else if (event.key === 'Enter' && active >= 0) {
            event.preventDefault()
            choose(input, active)
        } else if (event.key === 'Escape') {
            event.preventDefault()
            close(input)
        }
    })

    // Pressing the mouse would take the focus, and with it the list, before the click.
    document.addEventListener('mousedown', function (event) {
        if (event.target instanceof Element && event.target.closest('.jv2-suggestions')) {
            event.preventDefault()
        }
    })

    document.addEventListener('click', function (event) {
        var option = event.target instanceof Element ? event.target.closest('.jv2-suggestion') : null

        if (option) {
            var list = option.parentNode

            choose(document.getElementById(list.id.replace(/-suggestions$/, '')), Array.prototype.indexOf.call(list.children, option))
        }
    })

    document.addEventListener('focusout', function (event) {
        var input = field(event.target)

        if (input) {
            close(input)
        }
    })
})()
