/*
 * Light / dark theme switch.
 *
 * Runs in <head> so the theme is applied before the page is drawn (no flash
 * of the wrong colours). Which theme a page opens in:
 *   1. the visitor's own choice, made with the button and kept in localStorage;
 *   2. otherwise the device's light or dark setting (prefers-color-scheme),
 *      followed while it changes, until the visitor makes a choice;
 *   3. otherwise, and without JavaScript, the layout's data-theme="dark".
 * The button is any element with the attribute data-theme-toggle.
 */
(function () {
    'use strict';

    var STORAGE_KEY = 'sarrreg-theme';
    var root = document.documentElement;
    var deviceDark = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

    // Marks that JavaScript is running; CSS uses .js for script-only behaviour.
    root.classList.add('js');

    function savedTheme() {
        try {
            var theme = localStorage.getItem(STORAGE_KEY);
            return theme === 'light' || theme === 'dark' ? theme : null;
        } catch (error) {
            return null; // Storage blocked (private browsing): no saved choice.
        }
    }

    /* The device's setting, or null when the browser does not say (the layout's default stays). */
    function deviceTheme() {
        if (!deviceDark || deviceDark.media === 'not all') {
            return null;
        }
        return deviceDark.matches ? 'dark' : 'light';
    }

    function applyTheme(theme) {
        root.setAttribute('data-theme', theme);
        var button = document.querySelector('[data-theme-toggle]');
        if (button) {
            // The button names the theme you will switch TO.
            button.textContent = theme === 'dark' ? 'Light' : 'Dark';
        }
    }

    var initial = savedTheme() || deviceTheme();
    if (initial) {
        root.setAttribute('data-theme', initial);
    }

    // The device switches (for example at night) and the visitor has not chosen: follow it.
    if (deviceDark && deviceDark.addEventListener) {
        deviceDark.addEventListener('change', function () {
            if (!savedTheme()) {
                applyTheme(deviceDark.matches ? 'dark' : 'light');
            }
        });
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
