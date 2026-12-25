/**
 * The Plants list's second line of filters (species, trait, generation) on a phone
 * (DECISIONS D180): folded under "More filters" when it is not in use, so the
 * first plants are not pushed a screen down by boxes few visitors need. On a
 * wider screen the line always shows, and its "More filters" summary is
 * hidden (site.css), so the fold is opened again when the screen widens.
 *
 * Markup (templates/plants/index.php):
 *   <details class="plant-filters__more" open data-fold-on-phone> ... </details>
 * data-fold-on-phone is left out when one of its filters is in use:
 * the line then stays open on a phone too.
 *
 * Without JavaScript the fold stays open on every screen.
 */
(function () {
    'use strict';

    var fold = document.querySelector('.plant-filters__more[data-fold-on-phone]');
    if (!fold || !window.matchMedia) {
        return;
    }
    // The same width as the phone block of site.css (section 6).
    var phone = window.matchMedia('(max-width: 700px)');

    function fit() {
        fold.open = !phone.matches;
    }

    phone.addEventListener('change', fit);
    fit();
}());
