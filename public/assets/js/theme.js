/*
 * Light / dark theme switch.
 *
 * Runs in <head> so the saved theme is applied before the page is drawn
 * (no flash of the wrong colours). The choice is remembered in localStorage.
 * The button is any element with the attribute data-theme-toggle.
 */
(function () {
    'use strict';

    var STORAGE_KEY = 'sarrreg-theme';
    var root = document.documentElement;

    // Marks that JavaScript is running; CSS uses .js for script-only behaviour.
    root.classList.add('js');

    function savedTheme() {
        try {
            return localStorage.getItem(STORAGE_KEY);
        } catch (error) {
            return null; // Storage blocked (private browsing): use the default.
        }
    }

    function applyTheme(theme) {
        root.setAttribute('data-theme', theme);
        var button = document.querySelector('[data-theme-toggle]');
        if (button) {
            // The button names the theme you will switch TO.
            button.textContent = theme === 'dark' ? 'Light' : 'Dark';
        }
    }

    var initial = savedTheme();
    if (initial === 'light' || initial === 'dark') {
        root.setAttribute('data-theme', initial);
    }

    document.addEventListener('DOMContentLoaded', function () {
        applyTheme(root.getAttribute('data-theme') || 'dark');

        var button = document.querySelector('[data-theme-toggle]');
        if (!button) {
            return;
        }

        button.addEventListener('click', function () {
            var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            applyTheme(next);
            try {
                localStorage.setItem(STORAGE_KEY, next);
            } catch (error) {
                // Not saved; the theme still changes for this page.
            }
        });
    });
}());
