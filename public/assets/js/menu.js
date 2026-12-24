/*
 * The header's two menus.
 *
 * Phone-width menu: the "Menu" button (data-menu-toggle) opens and closes
 * every part of the header named in its aria-controls attribute (a list of
 * ids: the header's tools and the main menu), so the closed header is one
 * row. On wide screens those parts are always visible and the button is
 * hidden by CSS.
 *
 * The member's own menu (data-account-menu) is a <details> list that opens and
 * closes by itself; this only closes it when the member clicks elsewhere or
 * presses Escape, as a menu is expected to.
 *
 * On a phone the Admin pages' second menu (.sub-nav) is one row that scrolls
 * sideways; it is scrolled so that the page the Admin is on shows.
 */
(function () {
    'use strict';

    function setUpMainMenu() {
        var button = document.querySelector('[data-menu-toggle]');
        if (!button) {
            return;
        }

        var parts = (button.getAttribute('aria-controls') || '').split(/\s+/)
            .map(function (id) { return document.getElementById(id); })
            .filter(function (part) { return part !== null; });
        if (parts.length === 0) {
            return;
        }

        button.addEventListener('click', function () {
            var isOpen = button.getAttribute('aria-expanded') !== 'true';
            parts.forEach(function (part) {
                part.classList.toggle('is-open', isOpen);
            });
            button.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
    }

    function setUpAccountMenu() {
        var details = document.querySelector('[data-account-menu]');
        if (!details) {
            return;
        }

        document.addEventListener('click', function (event) {
            if (details.open && !details.contains(event.target)) {
                details.open = false;
            }
        });

        details.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && details.open) {
                details.open = false;
                details.querySelector('summary').focus();
            }
        });
    }

    function showCurrentAdminPage() {
        var bar = document.querySelector('.sub-nav');
        var current = bar && bar.querySelector('.is-current');
        if (!current) {
            return;
        }

        // Only the bar is scrolled, not the page; a bar that fits its line does not move.
        var link = current.getBoundingClientRect();
        var box = bar.getBoundingClientRect();
        bar.scrollLeft += link.left - box.left - (box.width - link.width) / 2;
    }

    setUpMainMenu();
    setUpAccountMenu();
    showCurrentAdminPage();
}());
