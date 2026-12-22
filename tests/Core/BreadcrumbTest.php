<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\View;
use SarrSelectReg\Tests\TestCase;

/**
 * The breadcrumb line above a page's heading (templates/partials/breadcrumb.php,
 * W3-18, DECISIONS D186): items separated by "›" with nothing after the last,
 * and every page drawing it through that one partial.
 */
final class BreadcrumbTest extends TestCase
{
    /** @param list<array{label: string, path?: string|null}> $crumbs */
    private function render(array $crumbs): string
    {
        $root = dirname(__DIR__, 2);
        $view = new View($root . '/templates', $root . '/public', '');

        return $view->partial('partials/breadcrumb', ['crumbs' => $crumbs]);
    }

    public function testItemsAreSeparatedAndTheLastHasNoTrailingMark(): void
    {
        $html = $this->render([
            ['label' => 'Crosses', 'path' => '/crosses'],
            ['label' => 'DC-000001', 'path' => '/crosses/DC-000001'],
        ]);

        $this->assertSame(1, preg_match(
            '~\A<nav class="breadcrumb" aria-label="Breadcrumb">\s*<a href="/crosses">Crosses</a> ›\s*<a href="/crosses/DC-000001">DC-000001</a>\s*</nav>\s*\z~',
            $html
        ), $html);
        $this->assertSame(1, substr_count($html, '›'), 'One mark between two items.');
    }

    public function testAnItemWithNoPathIsTheCurrentPage(): void
    {
        $html = $this->render([
            ['label' => 'Reviews', 'path' => '/reviews'],
            ['label' => 'Suggestion 7'],
        ]);

        $this->assertTrue(str_contains($html, '<a href="/reviews">Reviews</a> ›'));
        $this->assertTrue(str_contains($html, '<span aria-current="page">Suggestion 7</span>'));
    }

    public function testLabelsAreEscaped(): void
    {
        $html = $this->render([['label' => 'Tom & <b>Jerry</b>', 'path' => '/growers/1']]);

        $this->assertTrue(str_contains($html, 'Tom &amp; &lt;b&gt;Jerry&lt;/b&gt;'));
        $this->assertFalse(str_contains($html, '›'), 'A single item has no mark.');
    }

    public function testNoItemsDrawsNothing(): void
    {
        $this->assertSame('', trim($this->render([])));
    }

    public function testEveryTemplateUsesThePartial(): void
    {
        $root = dirname(__DIR__, 2) . '/templates';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        $ownLines = [];
        foreach ($files as $file) {
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            if ($relative === 'partials/breadcrumb.php') {
                continue;
            }
            if (str_contains((string) file_get_contents($file->getPathname()), 'class="breadcrumb"')) {
                $ownLines[] = $relative;
            }
        }

        $this->assertSame([], $ownLines, 'These templates draw their own breadcrumb line.');
    }
}
