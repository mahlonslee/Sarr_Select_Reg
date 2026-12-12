/**
 * The Directional Cross form: while "Self-pollinated" is ticked, the pollen
 * parent box is hidden, because a self has no pollen parent (DECISIONS D98).
 * Unticking brings the box back empty.
 *
 * Markup (templates/crosses/directional-form.php):
 *   <input type="checkbox" data-self-cross>
 *   <div data-self-cross-hides> ...the pollen parent field... </div>
 *
 * Without JavaScript the box stays on the page and the site ignores what is
 * in it when the tick box is ticked.
 */
(function () {
    'use strict';

    var tickBox = document.querySelector('[data-self-cross]');
    var hidden = document.querySelector('[data-self-cross-hides]');
    if (!tickBox || !hidden) {
        return;
    }
    var input = hidden.querySelector('input');
    var wasRequired = input.required;

    function update() {
        hidden.hidden = tickBox.checked;
        // A hidden required box would stop the form being sent.
        input.required = wasRequired && !tickBox.checked;
        if (tickBox.checked) {
            input.value = '';
        }
    }

    tickBox.addEventListener('change', update);
    update();
}());
