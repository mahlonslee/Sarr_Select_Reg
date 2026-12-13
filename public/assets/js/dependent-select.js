/*
 * Dependent dropdowns: show only the choices that belong to the choice made
 * in another dropdown (for example only the Varieties of the chosen Species).
 *
 * HTML it works with (see templates/partials/custom-field-input.php):
 *   <select id="custom-species">...</select>
 *   <select data-depends-on="custom-species">
 *       <option value="12" data-parent="3">...</option>
 *   </select>
 * Tick-box groups work the same way: a <fieldset data-depends-on="...">
 * whose <label data-parent="..."> wrappers are shown or hidden.
 *
 * A dropdown inside an element marked data-hide-when-empty hides that element
 * while none of its dependent choices belongs to the parent choice (the
 * variety of a species with no varieties, templates/plants/form-makeup.php).
 *
 * An option may carry a data-short-label: its words once the list is
 * narrowed to one parent's choices. A variety reads "Venosa (Purpurea)"
 * without JavaScript, where every variety is listed, and "Venosa" here (D198).
 *
 * Without JavaScript every choice is shown, and the server still rejects a
 * choice that does not belong to the parent choice.
 */
(function () {
    'use strict';

    /** Show only the choices of `child` whose data-parent matches the parent's value. */
    function filterChoices(parent, child) {
        var parentValue = parent.value;

        if (child.tagName === 'SELECT') {
            var anyMatches = false;
            Array.prototype.forEach.call(child.querySelectorAll('option[data-parent]'), function (option) {
                var matches = option.getAttribute('data-parent') === parentValue;
                anyMatches = anyMatches || matches;
                option.hidden = !matches;
                option.disabled = !matches;
                if (!matches && option.selected) {
                    child.value = '';
                }
            });
            var wrapper = child.closest('[data-hide-when-empty]');
            if (wrapper) {
                wrapper.hidden = !anyMatches;
            }
            return;
        }

        // A group of tick boxes.
        Array.prototype.forEach.call(child.querySelectorAll('[data-parent]'), function (wrapper) {
            var matches = wrapper.getAttribute('data-parent') === parentValue;
            wrapper.hidden = !matches;
            if (!matches) {
                Array.prototype.forEach.call(wrapper.querySelectorAll('input'), function (input) {
                    input.checked = false;
                });
            }
        });
    }

    /** Give each option of a narrowed dropdown its short words, where it has them. */
    function useShortLabels(child) {
        Array.prototype.forEach.call(child.querySelectorAll('option[data-short-label]'), function (option) {
            option.textContent = option.getAttribute('data-short-label');
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        Array.prototype.forEach.call(document.querySelectorAll('[data-depends-on]'), function (child) {
            var parent = document.getElementById(child.getAttribute('data-depends-on'));
            if (!parent) {
                return;
            }
            useShortLabels(child);
            filterChoices(parent, child);
            parent.addEventListener('change', function () {
                filterChoices(parent, child);
            });
        });
    });
}());
