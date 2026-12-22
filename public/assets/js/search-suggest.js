/*
 * Suggestions under a search box (D171).
 *
 * Any <input data-suggest="records|plants|crosses|cultivars"> gets a list of matching
 * records under it while the visitor types, read from /search/suggest (the
 * address is on this script's own tag, data-suggest-url, so the base URL of
 * the site is never guessed). Choosing one opens that record's page; the box
 * itself still searches as before, with or without this script.
 *
 * Keyboard: Down and Up move through the list, Enter opens the one chosen
 * (with none chosen, Enter searches as usual), Escape closes the list. For a
 * screen reader the box is a combobox and the list a listbox (WAI-ARIA 1.2),
 * and a hidden status line says how many suggestions there are.
 */
(function () {
    'use strict';

    var script = document.currentScript;
    var endpoint = script ? script.getAttribute('data-suggest-url') : null;

    /** Wait this long after the last key before asking, so a word typed quickly is one request. */
    var DELAY_MS = 250;

    /** Text worth asking about: any digit (an ID), or at least two characters (as SearchSuggestions::MIN_TEXT). */
    function worthAsking(text) {
        return /\d/.test(text) || text.length >= 2;
    }

    function attach(input, number) {
        var listId = (input.id || 'search-' + number) + '-suggestions';
        var scope = input.getAttribute('data-suggest') || 'records';
        var timer = null;
        var asked = 0;
        var items = [];
        var active = -1;

        // The box and its list share a positioned wrapper, so the list sits right under the box.
        var wrapper = document.createElement('span');
        wrapper.className = 'search-suggest';
        input.parentNode.insertBefore(wrapper, input);
        wrapper.appendChild(input);

        var list = document.createElement('ul');
        list.id = listId;
        list.className = 'search-suggest__list';
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-label', 'Suggestions');
        list.hidden = true;
        wrapper.appendChild(list);

        var status = document.createElement('span');
        status.className = 'visually-hidden';
        status.setAttribute('role', 'status');
        wrapper.appendChild(status);

        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-controls', listId);
        input.setAttribute('aria-expanded', 'false');

        function close() {
            window.clearTimeout(timer);
            asked++;
            status.textContent = '';
            list.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            active = -1;
        }

        function choose(index) {
            active = index;
            Array.prototype.forEach.call(list.children, function (option, place) {
                var isActive = place === index;
                option.classList.toggle('is-active', isActive);
                option.setAttribute('aria-selected', isActive ? 'true' : 'false');
                if (isActive) {
                    input.setAttribute('aria-activedescendant', option.id);
                    option.scrollIntoView({ block: 'nearest' });
                }
            });
        }

        function open(index) {
            window.location.href = items[index].url;
        }

        /** One option: the ID, then the name or parents, then the kind of record. Text only, never HTML. */
        function optionFor(item, index) {
            var option = document.createElement('li');
            option.id = listId + '-' + index;
            option.className = 'search-suggest__option';
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');

            var code = document.createElement('span');
            code.className = 'search-suggest__code';
            code.textContent = item.code;
            var label = document.createElement('span');
            label.className = 'search-suggest__label';
            label.textContent = item.label;
            var kind = document.createElement('span');
            kind.className = 'search-suggest__kind';
            kind.textContent = item.kind;
            option.appendChild(code);
            option.appendChild(label);
            option.appendChild(kind);

            // mousedown, not click: the box keeps the focus, so it does not close the list first.
            option.addEventListener('mousedown', function (event) {
                event.preventDefault();
                open(index);
            });

            return option;
        }

        function show(suggestions) {
            items = suggestions;
            list.textContent = '';
            items.forEach(function (item, index) {
                list.appendChild(optionFor(item, index));
            });
            active = -1;
            input.removeAttribute('aria-activedescendant');
            if (items.length === 0) {
                close();
                status.textContent = 'No suggestions';
                return;
            }
            status.textContent = items.length + (items.length === 1 ? ' suggestion' : ' suggestions');
            list.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        }

        function ask() {
            var text = input.value.trim();
            var mine = asked;
            function stillCurrent() {
                return mine === asked && input === document.activeElement && text === input.value.trim();
            }
            var address = endpoint + '?q=' + encodeURIComponent(text) + '&in=' + encodeURIComponent(scope);
            fetch(address, { headers: { Accept: 'application/json' } })
                .then(function (response) {
                    return response.ok ? response.json() : { suggestions: [] };
                })
                .then(function (data) {
                    // An answer to an older question, overtaken by a newer one, is dropped.
                    if (stillCurrent()) {
                        show(Array.isArray(data.suggestions) ? data.suggestions : []);
                    }
                })
                .catch(function () {
                    // No suggestions is fine: the search box still works.
                    if (stillCurrent()) {
                        show([]);
                    }
                });
        }

        input.addEventListener('input', function () {
            close();
            if (worthAsking(input.value.trim())) {
                timer = window.setTimeout(ask, DELAY_MS);
            }
        });

        input.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                if (!list.hidden) event.preventDefault();
                close();
                return;
            }
            if (list.hidden) {
                return;
            }
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                choose(active + 1 < items.length ? active + 1 : 0);
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                choose(active > 0 ? active - 1 : items.length - 1);
            } else if (event.key === 'Enter' && active >= 0) {
                event.preventDefault();
                open(active);
            }
        });

        input.addEventListener('blur', close);
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (!endpoint || !window.fetch) {
            return;
        }
        Array.prototype.forEach.call(document.querySelectorAll('input[data-suggest]'), attach);
    });
}());
