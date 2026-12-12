/*
 * Phone-width menu: the "Menu" button (data-menu-toggle) opens and closes the
 * main menu named by its aria-controls attribute. On wide screens the menu is
 * always visible and the button is hidden by CSS.
 */
(function () {
    'use strict';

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
}());
