/*
 * The plant form's Traits group follows the species chosen in its Makeup
 * group (D193): a trait that occurs in none of them is hidden and set back to
 * "Not recorded". Loaded by templates/plants/form-traits.php.
 *
 * HTML it works with:
 *   <select name="makeup[rows][0][species]">...</select>      (one per share row)
 *   <div class="trait-choices__one" data-species="3 5">        (empty: every species)
 *   <div class="trait-choices__one" data-species="3" data-recorded>  (never hidden)
 *
 * With no species chosen every trait shows. Without JavaScript every trait
 * shows, and the server refuses a trait newly set outside the plant's species.
 */
(function () {
    'use strict';

    function chosenSpecies(form) {
        var chosen = [];
        Array.prototype.forEach.call(form.querySelectorAll('select[name^="makeup[rows]"][name$="[species]"]'), function (select) {
            if (select.value !== '') {
                chosen.push(select.value);
            }
        });
        return chosen;
    }

    function update(form) {
        var chosen = chosenSpecies(form);
        Array.prototype.forEach.call(form.querySelectorAll('.trait-choices__one[data-species]'), function (trait) {
            var species = trait.getAttribute('data-species').split(' ').filter(function (id) { return id !== ''; });
            var applies = trait.hasAttribute('data-recorded') || species.length === 0 || chosen.length === 0
                || species.some(function (id) { return chosen.indexOf(id) !== -1; });
            trait.hidden = !applies;
            if (!applies) {
                Array.prototype.forEach.call(trait.querySelectorAll('select'), function (select) {
                    select.value = '';
                });
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var group = document.getElementById('field-traits');
        var form = group ? group.closest('form') : null;
        if (!form) {
            return;
        }
        update(form);
        form.addEventListener('change', function (event) {
            if (event.target.matches('select[name^="makeup[rows]"]')) {
                update(form);
            }
        });
    });
}());
