<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Pages;

use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * The About page (D149 choice 8): its parts, the numbers it takes from the
 * settings, and the link to it at the foot of every page.
 */
final class AboutPageTest extends ControllerTestCase
{
    public function testAboutHasEveryPartAndIsOpenToAVisitor(): void
    {
        $response = $this->send('GET', '/about');
        $page = $response->body();

        $this->assertSame(200, $response->status());
        foreach ([
            'What this is for', 'How records fit together', 'Stages', 'How a plant moves up', 'How to join',
            'What is public and what is private', 'Who runs the registry',
        ] as $heading) {
            $this->assertTrue(str_contains($page, "<h2>$heading</h2>"), "About has the part \"$heading\".");
        }
        $this->assertTrue(str_contains($page, 'href="/register"') && str_contains($page, 'href="/growers"'));
    }

    public function testTheNumbersOnAboutAreTheSettings(): void
    {
        $page = self::oneLine($this->send('GET', '/about')->body());

        // The defaults: the guidelines of D84 and the approval rule of D86.
        $this->assertTrue(str_contains($page, 'held in at least 3 collections'));
        $this->assertTrue(str_contains($page, 'from at least 2 growers'));
        $this->assertTrue(str_contains($page, 'at least 3 public photos'));
        $this->assertTrue(str_contains($page, 'two different Moderators (the first approves, a second confirms), or by one Admin.'));
        $this->assertTrue(str_contains($page, 'You are signed in at once.'));

        $changed = $this->app(null, [
            'evidence' => ['cultivar' => ['collections' => 1, 'report_growers' => 4, 'photos' => 1]],
            'review'   => ['registered_cultivar' => ['moderator_approvals' => 1, 'admin_alone' => false]],
            'accounts' => ['approve_new' => true],
        ]);
        $page = self::oneLine($changed->handle(new \SarrSelectReg\Core\Request('GET', '/about'))->body());

        $this->assertTrue(str_contains($page, 'held in at least 1 collection,'), 'One is said in the singular.');
        $this->assertTrue(str_contains($page, 'from at least 4 growers'));
        $this->assertTrue(str_contains($page, 'at least 1 public photo.'));
        $this->assertTrue(str_contains($page, 'It is approved by one Moderator.'));
        $this->assertTrue(str_contains($page, 'A site Admin looks at each new account'));
        $this->assertFalse(str_contains($page, 'You are signed in at once.'));
    }

    public function testWhoRunsTheRegistryIsItsOwnFile(): void
    {
        // The owner's own words go in this one file; About only includes it.
        $file = dirname(__DIR__, 2) . '/templates/pages/about-who-runs.php';
        $this->assertTrue(is_file($file));

        $words = trim(strip_tags((string) preg_replace('/<\?php.*?\?>/s', '', (string) file_get_contents($file))));
        $this->assertTrue($words !== '');
        $this->assertTrue(str_contains(self::oneLine(strip_tags($this->send('GET', '/about')->body())), self::oneLine($words)));
    }

    public function testEveryPageLinksToAboutAtItsFoot(): void
    {
        foreach (['/', '/plants', '/sign-in', '/no-such-page'] as $path) {
            $body = $this->send('GET', $path)->body();
            $footer = substr($body, (int) strpos($body, '<footer'));

            $this->assertTrue(str_contains($footer, '<a href="/about">About</a>'), $path);
        }
    }

    /** The text with every run of spaces and line breaks as one space, so a wrapped sentence can be looked for. */
    private static function oneLine(string $html): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $html));
    }
}
