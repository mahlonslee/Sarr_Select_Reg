/*
 * The running total of the plant form's species shares (DECISIONS D198):
 * adds up the Share boxes as they are typed and shows the sum under them,
 * marked when it is not 100.
 *
 * Markup (templates/plants/form-makeup.php):
 *   <input data-makeup-share ...> in each row
 *   <p class="makeup-total" id="field-makeup-total" role="status" hidden></p>
 *
 * The words follow the server's rule (PlantMakeupService::read()): shares
 * may come to less than 100, the rest then shows as "Unknown"; they may not
 * come to more. A box that does not read as a number is left out of the sum;
 * the server names it on Save. Without JavaScript the line stays hidden and
 * the server's check is the only one.
 */
(function () {
    'use strict';

    var line = document.getElementById('field-makeup-total');
    if (!line) {
        return;
    }
    var form = line.closest('form');
    var boxes = form ? form.querySelectorAll('[data-makeup-share]') : [];
    if (boxes.length === 0) {
        return;
    }

    /** A box's share as a number, as the server reads it: "12,5 %" is 12.5; anything else is 0. */
    function shareIn(box) {
        var text = box.value.trim().replace(/%$/, '').trim().replace(',', '.');
        return /^\d{1,3}(\.\d{1,2})?$/.test(text) ? parseFloat(text) : 0;
    }

    /** A number as the site writes a share: no trailing zeros, at most two decimals. */
    function format(number) {
        return String(Math.round(number * 100) / 100);
    }

    function update() {
        var total = 0;
        Array.prototype.forEach.call(boxes, function (box) {
            total += shareIn(box);
        });
        // In hundredths, so 33.33 + 33.33 + 33.34 is exactly 100.
        total = Math.round(total * 100) / 100;

        var words = 'Total: ' + format(total) + '%';
        var state = '';
        if (total > 100) {
            words += '. More than 100 cannot be saved.';
            state = 'over';
        } else if (total > 0 && total < 100) {
            words += '. The other ' + format(100 - total) + '% will show as "Unknown".';
            state = 'short';
        }
        line.textContent = words;
        line.classList.toggle('makeup-total--over', state === 'over');
        line.classList.toggle('makeup-total--short', state === 'short');
        line.hidden = false;
    }

    Array.prototype.forEach.call(boxes, function (box) {
        box.addEventListener('input', update);
    });
    update();
}());
