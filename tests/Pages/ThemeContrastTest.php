<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Pages;

use SarrSelectReg\Tests\TestCase;

/**
 * The colours of both themes are far enough apart to read (D149 choices 15
 * and 16: WCAG 2.2 level AA).
 *
 * The test reads the colour variables at the top of public/assets/css/site.css
 * and works out the contrast of each pair that the stylesheet puts together,
 * for the light theme and the dark one. Text needs 4.5 to 1; the edge of a
 * form field and the focus outline need 3 to 1 against what is behind them.
 *
 * When a rule in site.css puts two colours together that are not in a list
 * below, add the pair here: the test only knows the pairs it is told about.
 */
final class ThemeContrastTest extends TestCase
{
    /** WCAG 1.4.3: ordinary text against its background. */
    private const TEXT = 4.5;

    /** WCAG 1.4.11: the parts of a control, and the focus outline, against what is beside them. */
    private const SHAPE = 3.0;

    /**
     * Text, and the colour it is written on.
     *
     * @var list<array{string, string}>
     */
    private const TEXT_PAIRS = [
        // Page text, on the page and on a card.
        ['color-text', 'color-background'],
        ['color-text', 'color-surface'],
        ['color-muted', 'color-background'],
        ['color-muted', 'color-surface'],
        ['color-heading', 'color-background'],
        ['color-heading', 'color-surface'],
        // Links and outlined buttons.
        ['color-link', 'color-background'],
        ['color-link', 'color-surface'],
        ['color-link-hover', 'color-background'],
        ['color-link-hover', 'color-surface'],
        // Filled buttons, the current menu item, the "delete" button.
        ['color-accent-text', 'color-accent'],
        ['color-accent-text', 'color-accent-hover'],
        ['color-danger-text', 'color-error'],
        // The header.
        ['color-header-text', 'color-header-background'],
        // Messages (.flash) are drawn on a card; an error under a field can also be on the page.
        ['color-success', 'color-surface'],
        ['color-warning', 'color-surface'],
        ['color-error', 'color-surface'],
        ['color-error', 'color-background'],
        // Stage pills.
        ['stage-text', 'stage-1'],
        ['stage-text', 'stage-2'],
        ['stage-text', 'stage-3'],
        ['stage-text', 'stage-4'],
        ['stage-5-text', 'stage-5'],
        // The hybrid class pill.
        ['class-pill-text', 'class-pill'],
        // The trait pill.
        ['trait-pill-text', 'trait-pill'],
        // The group-level pills on About.
        ['group-text', 'group-1'],
        ['group-text', 'group-2'],
        ['group-text', 'group-3'],
    ];

    /**
     * A line that has to be seen, and the colour beside it.
     *
     * @var list<array{string, string}>
     */
    private const SHAPE_PAIRS = [
        // A form field is filled with the page colour and stands on a card or on the page.
        ['color-field-border', 'color-background'],
        ['color-field-border', 'color-surface'],
        // The focus outline, on the page, on a card and (in the header's own colour) on the header.
        ['color-focus', 'color-background'],
        ['color-focus', 'color-surface'],
        ['color-header-text', 'color-header-background'],
        // The makeup bar: each species' fixed colour, and the plain one, against the card it is drawn on.
        ['species-alata', 'color-surface'],
        ['species-flava', 'color-surface'],
        ['species-leucophylla', 'color-surface'],
        ['species-minor', 'color-surface'],
        ['species-psittacina', 'color-surface'],
        ['species-purpurea', 'color-surface'],
        ['species-purpurea-purpurea', 'color-surface'],
        ['species-purpurea-venosa', 'color-surface'],
        ['species-purpurea-montana', 'color-surface'],
        ['species-purpurea-rosea', 'color-surface'],
        ['species-rubra', 'color-surface'],
        ['species-rubra-jonesii', 'color-surface'],
        ['species-alabamensis', 'color-surface'],
        ['species-rubra-alabamensis', 'color-surface'],
        ['species-oreophila', 'color-surface'],
        ['species-other', 'color-surface'],
    ];

    /**
     * Pills that stand for neighbouring levels, and how far apart they must be to be
     * told apart at a glance (D185): Registered Cultivar is clearly stronger than
     * Cultivar, and the three group pills on About are clear steps in the dark theme too.
     *
     * @var list<array{string, string, float, list<string>}> front, back, contrast needed, themes
     */
    private const STEP_PAIRS = [
        ['stage-4', 'stage-5', 3.0, ['light', 'dark']],
        ['group-1', 'group-2', 1.4, ['dark']],
        ['group-2', 'group-3', 1.4, ['dark']],
    ];

    public function testTextCanBeReadInBothThemes(): void
    {
        $this->assertPairsReach(self::TEXT_PAIRS, self::TEXT);
    }

    public function testFieldEdgesAndTheFocusOutlineShowInBothThemes(): void
    {
        $this->assertPairsReach(self::SHAPE_PAIRS, self::SHAPE);
    }

    public function testNeighbouringPillsAreToldApart(): void
    {
        $themes = self::themes();
        foreach (self::STEP_PAIRS as [$one, $other, $needed, $inThemes]) {
            foreach ($inThemes as $theme) {
                $contrast = self::contrast($themes[$theme][$one], $themes[$theme][$other]);
                $this->assertTrue(
                    $contrast >= $needed,
                    sprintf('%s theme: --%s and --%s are %.2f to 1 apart; they need %.1f.', $theme, $one, $other, $contrast, $needed)
                );
            }
        }
    }

    public function testAnInactivePageLinkIsNotMadeFainter(): void
    {
        // Its colour is --color-muted, checked above; an opacity would take it under 4.5 to 1 again.
        $found = preg_match('/\.pagination__link\.is-disabled\s*\{([^}]*)\}/', self::stylesheet(), $rule);

        $this->assertSame(1, $found);
        $this->assertTrue(str_contains($rule[1], 'var(--color-muted)'));
        $this->assertFalse(str_contains($rule[1], 'opacity'));
    }

    public function testTheContrastSumIsTheStandardOne(): void
    {
        // The two ends of the scale, and a pair with a published answer (#767676 on white is 4.54).
        $this->assertSame(21.0, round(self::contrast('#000000', '#ffffff'), 2));
        $this->assertSame(1.0, round(self::contrast('#abcdef', '#abcdef'), 2));
        $this->assertSame(4.54, round(self::contrast('#767676', '#ffffff'), 2));
    }

    public function testBothThemesSetTheSameColours(): void
    {
        $themes = self::themes();

        $this->assertSame(array_keys($themes['light']), array_keys($themes['dark']), 'A colour set in one theme is set in the other.');
    }

    public function testTheStylesheetSetsColoursOnlyInItsThemeSection(): void
    {
        $css = self::stylesheet();
        $afterThemes = substr($css, (int) strpos($css, '/* 2. Base elements'));

        // The square drawn on a photo is white whatever the theme (it lies on the photo, not the page).
        $afterThemes = str_replace('border: 2px solid #fff;', '', $afterThemes);

        $this->assertSame(0, preg_match('/#[0-9a-fA-F]{3,8}\b/', $afterThemes), 'A colour written out below section 1 escapes this test.');
    }

    /**
     * @param list<array{string, string}> $pairs
     */
    private function assertPairsReach(array $pairs, float $needed): void
    {
        foreach (self::themes() as $theme => $colours) {
            foreach ($pairs as [$front, $back]) {
                $this->assertTrue(isset($colours[$front], $colours[$back]), "The $theme theme sets --$front and --$back.");
                $contrast = self::contrast($colours[$front], $colours[$back]);
                $this->assertTrue(
                    $contrast >= $needed,
                    sprintf('%s theme: --%s on --%s is %.2f to 1; it needs %.1f.', $theme, $front, $back, $contrast, $needed)
                );
            }
        }
    }

    /**
     * The colour variables of each theme, as site.css sets them.
     *
     * @return array{light: array<string, string>, dark: array<string, string>}
     */
    private static function themes(): array
    {
        $themes = [];
        foreach (['light', 'dark'] as $theme) {
            $found = preg_match('/\[data-theme="' . $theme . '"\]\s*\{(.*?)\}/s', self::stylesheet(), $block);
            if ($found !== 1) {
                throw new \RuntimeException("site.css has no block for the $theme theme.");
            }
            preg_match_all('/--([a-z0-9-]+):\s*(#[0-9a-fA-F]{6})\b/', $block[1], $matches);
            $themes[$theme] = array_combine($matches[1], $matches[2]);
        }

        return $themes;
    }

    private static function stylesheet(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/site.css');
    }

    /** The contrast of two colours (#rrggbb), from 1 (the same) to 21 (black on white), as WCAG defines it. */
    private static function contrast(string $one, string $other): float
    {
        $lighter = max(self::luminance($one), self::luminance($other));
        $darker = min(self::luminance($one), self::luminance($other));

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    /** How light a colour is, from 0 (black) to 1 (white): WCAG's "relative luminance". */
    private static function luminance(string $colour): float
    {
        $parts = [];
        foreach ([1, 3, 5] as $start) {
            $part = hexdec(substr($colour, $start, 2)) / 255;
            $parts[] = $part <= 0.04045 ? $part / 12.92 : (($part + 0.055) / 1.055) ** 2.4;
        }

        return 0.2126 * $parts[0] + 0.7152 * $parts[1] + 0.0722 * $parts[2];
    }
}
