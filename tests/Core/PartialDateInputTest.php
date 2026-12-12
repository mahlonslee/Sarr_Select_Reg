<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\View;
use SarrSelectReg\Tests\TestCase;

/**
 * The one date input of the site (templates/partials/partial-date-input.php).
 *
 * The old "Array to string conversion" at line 14 of that file (error log, 2026-12-06)
 * came from a hand-made request that sent a box as a list (report_date[year][]=2026):
 * the service refused the date, and drawing the form again turned the list into text.
 * The partial now draws such a box empty. ReportControllerTest covers one form; this
 * test covers the partial itself, for every part.
 */
final class PartialDateInputTest extends TestCase
{
    private function render(mixed $value): string
    {
        $root = dirname(__DIR__, 2);
        $view = new View($root . '/templates', $root . '/public', '');

        return $view->partial('partials/partial-date-input', ['name' => 'sown', 'id' => 'field-sown', 'value' => $value]);
    }

    public function testAPlainDateIsDrawnBack(): void
    {
        $html = $this->render(['year' => '2024', 'month' => '6', 'day' => '15', 'approx' => '1']);

        $this->assertTrue(str_contains($html, 'value="2024"'), 'The year is drawn back.');
        $this->assertTrue(str_contains($html, '<option value="6" selected>'), 'The month is chosen.');
        $this->assertTrue(str_contains($html, '<option value="15" selected>'), 'The day is chosen.');
        $this->assertTrue(str_contains($html, 'value="1" checked'), 'Approximate is ticked.');
    }

    public function testPartsSentAsListsAreDrawnEmptyNotAnError(): void
    {
        // Before the fix this raised "Array to string conversion".
        $html = $this->render(['year' => ['2024'], 'month' => ['6'], 'day' => ['15'], 'approx' => ['1']]);

        $this->assertTrue(str_contains($html, 'name="sown[year]" id="field-sown-year" value=""'), 'The year box is empty.');
        $this->assertFalse(str_contains($html, ' selected>'), 'No month or day is chosen.');
        $this->assertFalse(str_contains($html, 'Array'), 'No list is turned into text.');
    }

    public function testNoValueAtAllIsAnEmptyDate(): void
    {
        $html = $this->render([]);

        $this->assertTrue(str_contains($html, 'id="field-sown-year" value=""'), 'The year box is empty.');
        $this->assertFalse(str_contains($html, ' checked'), 'Approximate is not ticked.');
    }
}
