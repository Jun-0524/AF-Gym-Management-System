/* AF Gym Step 19: progressive-enhancement mobile navigation.
   No account/session data is read or modified. */
(() => {
    'use strict';
    const headers = [...document.querySelectorAll('header.navbar')];
    if (!headers.length) return;
    const desktop = window.matchMedia('(min-width: 1001px)');

    for (const header of headers) {
        const toggle = header.querySelector('.af-nav-toggle');
        const nav = header.querySelector('#af-primary-nav');
        if (!toggle || !nav) continue;
        // Enable the collapsing menu only after the controls are wired up.
        const closeMenu = () => {
            header.classList.remove('af-menu-open');
            toggle.setAttribute('aria-expanded', 'false');
            toggle.setAttribute('aria-label', 'Open navigation menu');
        };
        toggle.addEventListener('click', () => {
            const open = !header.classList.contains('af-menu-open');
            header.classList.toggle('af-menu-open', open);
            toggle.setAttribute('aria-expanded', String(open));
            toggle.setAttribute('aria-label', open ? 'Close navigation menu' : 'Open navigation menu');
        });
        nav.addEventListener('click', (event) => {
            if (event.target.closest('a')) closeMenu();
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && header.classList.contains('af-menu-open')) {
                closeMenu();
                toggle.focus();
            }
        });
        document.addEventListener('click', (event) => {
            if (!header.contains(event.target)) closeMenu();
        });
        const closeWhenDesktop = () => { if (desktop.matches) closeMenu(); };
        if (desktop.addEventListener) desktop.addEventListener('change', closeWhenDesktop);
        else desktop.addListener(closeWhenDesktop);

        // Mark the current route in the primary navigation, without changing hrefs.
        if (!nav.querySelector('[aria-current="page"]')) {
            for (const link of nav.querySelectorAll('a[href]')) {
                try {
                    const destination = new URL(link.getAttribute('href'), document.baseURI);
                    if (destination.pathname === window.location.pathname &&
                        destination.search === window.location.search &&
                        !destination.hash) {
                        link.setAttribute('aria-current', 'page');
                        break;
                    }
                } catch (_) { /* Ignore malformed links. */ }
            }
        }
    }
    document.documentElement.classList.add('af-js');
})();
