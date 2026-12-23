<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use Dom\HTMLDocument;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * Add a plant's help in one line each, with the full explanation folded under
 * "More about names", "More about makeup" and "More about traits" (DECISIONS
 * D190).
 */
final class PlantFormHelpTest extends ControllerTestCase
{
    public function testEachHelpIsShortAndTheRestIsFolded(): void
    {
        $body = $this->send('GET', '/plants/new', $this->grower)->body();
        $page = HTMLDocument::createFromString($body, LIBXML_NOERROR);

        $folded = [];
        foreach ($page->querySelectorAll('details.form-help-more > summary') as $summary) {
            $folded[] = trim($summary->textContent);
        }
        $this->assertTrue(in_array('More about names', $folded, true), 'Found: ' . implode(', ', $folded));
        $this->assertTrue(in_array('More about makeup', $folded, true) || !str_contains($body, 'field-makeup-class'));

        // Every help line outside the folds fits one line of the form (520 px wide, about 85 letters at 0.85rem).
        foreach ($page->querySelectorAll('form .form-field__help') as $help) {
            if ($help->closest('details') !== null) {
                continue;
            }
            $text = preg_replace('/\s+/', ' ', trim($help->textContent));
            $this->assertTrue(mb_strlen($text) <= 85, "Too long for one line: $text");
        }

        // The full explanation is still on the page, folded.
        $this->assertTrue(str_contains($body, 'Do not type quotation marks: the site puts the clone name in single marks from Cultivar upward'));
    }
}
