/*
 * Member area behaviour (resources/views/components/member/layout.blade.php): the sidebar's
 * collapsed state (same localStorage key as the Nova sidebar), the mobile drawer and the
 * account menu. DOM APIs only (CSP: no inline handlers, no eval). Loaded in <head> without
 * defer so the collapsed state applies before the first paint.
 */
(function () {
    var root = document.documentElement
    var STORAGE_KEY = 'ppx-sidebar-collapsed'

    function readCollapsed() {
        try {
            return window.localStorage.getItem(STORAGE_KEY) === '1'
        } catch (e) {
            return false
        }
    }

    function writeCollapsed(collapsed) {
        try {
            window.localStorage.setItem(STORAGE_KEY, collapsed ? '1' : '0')
        } catch (e) {
            // Storage blocked: the state lasts for this page only.
        }
    }

    root.classList.toggle('ppx-sidebar-collapsed', readCollapsed())

    document.addEventListener('DOMContentLoaded', function () {
        // Greeting by the visitor's own time of day (the server can only guess the time zone).
        var greeting = document.querySelector('[data-ppx-greeting]')

        if (greeting) {
            var hour = new Date().getHours()
            greeting.textContent = hour < 12 ? 'Good morning' : (hour < 18 ? 'Good afternoon' : 'Good evening')
        }

        var collapse = document.querySelector('[data-ppx-collapse]')
        var openButton = document.querySelector('[data-ppx-drawer-open]')
        var sidebar = document.getElementById('ppx-sidebar')
        var overlay = document.querySelector('.ppx-member__overlay')
        // Header menus: the account menu and the help panel (a button and the panel it controls).
        var menus = []

        document.querySelectorAll('[data-ppx-account], [data-ppx-menu]').forEach(function (button) {
            var panel = document.getElementById(button.getAttribute('aria-controls'))

            if (panel) {
                menus.push({ button: button, panel: panel })
            }
        })

        // Collapse (desktop): icons only, names as tooltips and for screen readers.
        function applyCollapsed(collapsed) {
            root.classList.toggle('ppx-sidebar-collapsed', collapsed)

            if (collapse) {
                collapse.setAttribute('aria-expanded', collapsed ? 'false' : 'true')
                collapse.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar')
            }

            document.querySelectorAll('.ppx-sidebar__item').forEach(function (item) {
                if (collapsed) {
                    item.setAttribute('title', item.getAttribute('data-ppx-label'))
                } else {
                    item.removeAttribute('title')
                }
            })
        }

        applyCollapsed(readCollapsed())

        if (collapse) {
            collapse.addEventListener('click', function () {
                var collapsed = !root.classList.contains('ppx-sidebar-collapsed')
                writeCollapsed(collapsed)
                applyCollapsed(collapsed)
            })
        }

        // Drawer (tablets and phones), opened by the header button.
        function setDrawer(open) {
            root.classList.toggle('ppx-member-menu-open', open)

            if (overlay) {
                overlay.hidden = !open
            }

            if (openButton) {
                openButton.setAttribute('aria-expanded', open ? 'true' : 'false')
            }

            if (open && sidebar) {
                var first = sidebar.querySelector('.ppx-sidebar__item')

                if (first) {
                    first.focus()
                }
            } else if (!open && openButton && sidebar && sidebar.contains(document.activeElement)) {
                openButton.focus()
            }
        }

        if (openButton) {
            openButton.addEventListener('click', function () { setDrawer(true) })
        }

        document.querySelectorAll('[data-ppx-drawer-close]').forEach(function (element) {
            element.addEventListener('click', function () { setDrawer(false) })
        })

        // Leaving the tablet layout closes the drawer.
        if (window.matchMedia) {
            var desktop = window.matchMedia('(min-width: 1024px)')
            var onChange = function () { if (desktop.matches) { setDrawer(false) } }

            if (desktop.addEventListener) {
                desktop.addEventListener('change', onChange)
            }
        }

        // Account menu and help panel: one open at a time.
        function setMenu(menu, open) {
            menu.button.setAttribute('aria-expanded', open ? 'true' : 'false')
            menu.panel.hidden = !open

            if (open) {
                var firstItem = menu.panel.querySelector('a, button')

                if (firstItem) {
                    firstItem.focus()
                }
            }
        }

        menus.forEach(function (menu) {
            menu.button.addEventListener('click', function () {
                var open = menu.button.getAttribute('aria-expanded') !== 'true'

                menus.forEach(function (other) {
                    if (other !== menu) {
                        setMenu(other, false)
                    }
                })

                setMenu(menu, open)
            })
        })

        document.addEventListener('click', function (event) {
            menus.forEach(function (menu) {
                if (!menu.panel.hidden && !menu.button.contains(event.target) && !menu.panel.contains(event.target)) {
                    setMenu(menu, false)
                }
            })
        })

        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape') {
                return
            }

            var openMenu = menus.filter(function (menu) { return !menu.panel.hidden })[0]

            if (openMenu) {
                setMenu(openMenu, false)
                openMenu.button.focus()
            } else if (root.classList.contains('ppx-member-menu-open')) {
                setDrawer(false)
            }
        })
    })
})()
