/*
 * The header's two menus.
 *
 * Phone-width menu: the "Menu" button (data-menu-toggle) opens and closes the
 * main menu named by its aria-controls attribute. On wide screens the menu is
 * always visible and the button is hidden by CSS.
 *
 * The member's own menu (data-account-menu) is a <details> list that opens and
 * closes by itself; this only closes it when the member clicks elsewhere or
 * presses Escape, as a menu is expected to.
 */
(function () {
    'use strict';

    function setUpMainMenu() {
        var button = document.querySelector('[data-menu-toggle]');
        if (!button) {
            return;
        }

        var menu = document.getElementById(button.getAttribute('aria-controls'));
        if (!menu) {
            return;
        }

        button.addEventListener('click', function () {
            var isOpen = menu.classList.toggle('is-open');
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

    setUpMainMenu();
    setUpAccountMenu();
}());
