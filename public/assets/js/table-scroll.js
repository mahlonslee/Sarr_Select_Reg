/*
 * Wide tables and the keyboard.
 *
 * A table wider than its box (.table-scroll) scrolls sideways inside it. A
 * mouse or a finger can do that anywhere; the keyboard can only scroll a box
 * that has the focus, and not every browser lets a plain box take it. So a
 * box that really is scrolling is made a stop for the Tab key, with a name a
 * screen reader can say. A table that fits is left alone, so the Tab key
 * gets no stops that do nothing.
 *
 * Checked again when the window changes size, since a table that fits a wide
 * window may not fit a narrow one.
 */
(function () {
    'use strict';

    function update() {
        var boxes = document.querySelectorAll('.table-scroll');

        Array.prototype.forEach.call(boxes, function (box) {
            if (box.scrollWidth > box.clientWidth) {
                box.setAttribute('tabindex', '0');
                box.setAttribute('role', 'group');
                box.setAttribute('aria-label', 'Table, scrolls sideways');
            } else {
                box.removeAttribute('tabindex');
                box.removeAttribute('role');
                box.removeAttribute('aria-label');
            }
        });
    }

    document.addEventListener('DOMContentLoaded', update);
    window.addEventListener('resize', update);
}());
