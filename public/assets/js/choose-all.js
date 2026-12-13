/**
 * Admin > Varieties from names (R3-8): a button per group of proposals that
 * chooses the same answer (Set) on every row the group shows. It only ticks
 * the radio buttons; nothing is saved until "Save these choices" is pressed,
 * and each row can still be changed before that.
 *
 * Markup (templates/admin/variety-matches.php):
 *   <div data-choose-all-group>
 *     <p hidden data-choose-all-show>
 *       <button type="button" data-choose-all="set">...</button>
 *     </p>
 *     ...rows with <input type="radio" value="set">...
 *   </div>
 *
 * Without JavaScript the button stays hidden, and each row is ticked by hand.
 */
(function () {
    'use strict';

    var groups = document.querySelectorAll('[data-choose-all-group]');
    Array.prototype.forEach.call(groups, function (group) {
        var holder = group.querySelector('[data-choose-all-show]');
        var button = group.querySelector('[data-choose-all]');
        if (!holder || !button) {
            return;
        }
        holder.hidden = false;

        button.addEventListener('click', function () {
            var value = button.getAttribute('data-choose-all');
            var radios = group.querySelectorAll('input[type="radio"]');
            Array.prototype.forEach.call(radios, function (radio) {
                if (radio.value === value) {
                    radio.checked = true;
                }
            });
        });
    });
}());
