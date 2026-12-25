/**
 * The cross and plant forms: "Crossed back to" shows only while it has a
 * meaning (DECISIONS D230), which is when the generation chosen is a backcross
 * and the record has two parents.
 *
 * Markup (templates/partials/generation-fields.php, and the tick boxes of the
 * two forms):
 *   <select name="generation"> ... <option data-backcross> ... </select>
 *   <div data-backcross-to> ...the "Crossed back to" field... </div>
 *   <input type="checkbox" data-no-two-parents>   "Self-pollinated" / "Not from a recorded cross"
 *
 * What was chosen in the hidden box is kept in case it is shown again; the
 * site ignores it when the form is sent. Without JavaScript the box always
 * shows.
 */
(function () {
    'use strict';

    var fields = document.querySelector('[data-generation-fields]');
    if (!fields) {
        return;
    }
    var generation = fields.querySelector('select[name="generation"]');
    var crossedBackTo = fields.querySelector('[data-backcross-to]');
    var tickBox = document.querySelector('[data-no-two-parents]');

    function update() {
        var isBackcross = generation.options[generation.selectedIndex].hasAttribute('data-backcross');
        crossedBackTo.hidden = !isBackcross || (tickBox !== null && tickBox.checked);
    }

    generation.addEventListener('change', update);
    if (tickBox) {
        tickBox.addEventListener('change', update);
    }
    update();
}());
