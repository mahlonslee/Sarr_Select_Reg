<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Pages;

use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * The About page (D149 choice 8, D174): its parts and their order, the
 * group-level pills, the numbers it takes from the settings, the
 * classification read from the lists (D196), and the link to it at the foot
 * of every page.
 */
final class AboutPageTest extends ControllerTestCase
{
    public function testAboutHasEveryPartAndIsOpenToAVisitor(): void
    {
        $response = $this->send('GET', '/about');
        $page = $response->body();

        $this->assertSame(200, $response->status());
        foreach ([
            'What this is for', 'Stages', 'How records fit together', 'How a plant moves up', 'How to join',
            'How plants are classified', 'What is public and what is private', 'Who runs the registry',
        ] as $heading) {
            $this->assertTrue(str_contains($page, "<h2>$heading</h2>"), "About has the part \"$heading\".");
        }
        $this->assertTrue(str_contains($page, 'href="/register"') && str_contains($page, 'href="/growers"'));
    }

    public function testStagesComeBeforeHowRecordsFitTogether(): void
    {
        $page = $this->send('GET', '/about')->body();

        $stages = strpos($page, '<h2>Stages</h2>');
        $records = strpos($page, '<h2>How records fit together</h2>');
        $movesUp = strpos($page, '<h2>How a plant moves up</h2>');

        $this->assertTrue($stages !== false && $records !== false && $movesUp !== false);
        $this->assertTrue($stages < $records, 'Stages comes first (D174).');
        $this->assertTrue($records < $movesUp, '"How a plant moves up" still follows them.');
    }

    public function testTheGroupLevelsHavePillsOfTheirOwnLeadingToTheFirstStage(): void
    {
        $page = $this->send('GET', '/about')->body();
        $records = substr($page, (int) strpos($page, '<h2>How records fit together</h2>'));
        $records = substr($records, 0, (int) strpos($records, '</section>'));

        // The three group levels, widest first, each in its own group colour.
        $levels = [
            'group-pill--1' => 'Directional Cross',
            'group-pill--2' => 'Seed Cross',
            'group-pill--3' => 'Growout',
        ];
        $last = 0;
        foreach ($levels as $class => $name) {
            $pill = "<span class=\"group-pill $class\">$name</span>";
            $at = strpos($records, $pill);
            $this->assertTrue($at !== false, "$name has its group pill.");
            $this->assertTrue($at >= $last, "$name comes in order.");
            $last = (int) $at;
        }

        // A group pill never borrows a stage colour, and the line ends at the first stage.
        $this->assertSame(0, preg_match('/class="group-pill[^"]*stage-pill/', $records));
        $this->assertTrue(str_contains($records, '<li><span class="stage-pill stage-pill--1">Individual Plant Record</span></li>'));
        $this->assertTrue(str_contains(self::oneLine($records), 'it becomes an Individual Plant Record, the first of the stages above'));
    }

    public function testTheGroupPillColoursAreNotStageColours(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/site.css');

        foreach (['light' => '/:root,\s*\[data-theme="light"\]\s*\{(.*?)\n\}/s', 'dark' => '/\[data-theme="dark"\]\s*\{(.*?)\n\}/s'] as $theme => $pattern) {
            $this->assertSame(1, preg_match($pattern, $css, $block), "The $theme theme is found.");
            preg_match_all('/--(stage-\d|group-\d):\s*(#[0-9a-fA-F]{6})/', $block[1], $found, PREG_SET_ORDER);

            $stage = $group = [];
            foreach ($found as [, $name, $colour]) {
                if (str_starts_with($name, 'group')) {
                    $group[$name] = strtolower($colour);
                } else {
                    $stage[$name] = strtolower($colour);
                }
            }

            $this->assertSame(3, count($group), "The $theme theme sets three group colours.");
            $this->assertSame([], array_intersect($group, $stage), "In the $theme theme no group colour is a stage colour.");
        }
    }

    public function testClassificationShowsTheLevelsAndLinksToBrowse(): void
    {
        $section = self::classificationSection($this->send('GET', '/about')->body());

        $this->assertTrue(str_contains($section, '<ol class="classification-levels">'));
        $at = 0;
        foreach (['All plants', 'class-pill">Pure Species', 'class-pill">Two-species hybrid', 'class-pill">Complex Hybrid', 'species', 'var.', 'trait-pill">traits'] as $level) {
            $found = strpos($section, $level, $at);
            $this->assertTrue($found !== false, "The level \"$level\" comes in order.");
            $at = (int) $found;
        }
        $this->assertTrue(str_contains($section, 'href="/classification">Browse by classification</a>'));
    }

    public function testClassificationListsTheEightSpeciesWithTheirVarietiesAndTraits(): void
    {
        $text = self::oneLine(strip_tags(self::classificationSection($this->send('GET', '/about')->body())));

        // The lists as migration 0051 left them (D193), in the list's order.
        $this->assertTrue(str_contains($text, 'Alata Varieties: Alata, Atrorubra, Cuprea, Nigropurpurea, Ornata, Rubrioperculata.'));
        $this->assertTrue(str_contains($text, 'Purpurea Varieties: Rosea, Montana, Venosa, Purpurea.'));
        $this->assertTrue(str_contains($text, 'Leucophylla No varieties listed.'));
        $this->assertTrue(str_contains($text, 'Oreophila No varieties listed. No traits currently listed.'));
        $this->assertFalse(str_contains($text, 'Purpurea Venosa'), 'The forms that became varieties are not species here.');

        // Traits by their short names, the full name for a screen reader; WDwarf under Flava only.
        $section = self::classificationSection($this->send('GET', '/about')->body());
        $flava = substr($section, (int) strpos($section, '<dt>Flava</dt>'));
        $flava = substr($flava, 0, (int) strpos($flava, '</dd>'));
        $this->assertTrue(str_contains($flava, 'title="WDwarf (Waccamaw Dwarf)"><span aria-hidden="true">WDwarf</span>'));
        $this->assertTrue(str_contains($flava, '>Lidless</span>'));
        $this->assertSame(1, substr_count($section, 'aria-hidden="true">WDwarf</span>'));
    }

    public function testTheCardHasAKeyToTheTraitPills(): void
    {
        $section = self::classificationSection($this->send('GET', '/about')->body());
        $key = substr($section, (int) strpos($section, '<p class="trait-key">'));
        $key = substr($key, 0, (int) strpos($key, '</p>'));

        // Each pill, then what it stands for; a phone shows no hover title (D197).
        $this->assertTrue(str_contains($key, '<span class="trait-pill">AF</span> Anthocyanin-free'));
        $this->assertTrue(str_contains($key, '<span class="trait-pill">VL</span> Veinless'));
        $this->assertTrue(str_contains($key, '<span class="trait-pill">WDwarf</span> Waccamaw Dwarf'));
        $this->assertTrue(str_contains($key, '<span class="trait-pill">Lidless</span></span>'), 'Lidless needs no words after it.');
        $this->assertTrue(str_contains($key, '<span class="trait-key__sep" aria-hidden="true">·</span>'));
        $this->assertSame(
            'The trait pills stand for: AF Anthocyanin-free · Lidless · VL Veinless · WDwarf Waccamaw Dwarf',
            self::oneLine(strip_tags($key))
        );
        // It comes after the species, before the WDwarf line.
        $this->assertTrue(strpos($section, '<p class="trait-key">') > strpos($section, '<dt>Oreophila</dt>'));
    }

    public function testTheLevelsAreSeparatedLikeThePlantPagesLine(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/site.css');

        // "›" as in "Pure Species › Purpurea › var. Venosa" (D197); the group levels keep their arrow.
        $this->assertSame(1, preg_match('/\.classification-levels li \+ li::before \{[^}]*content: "\\\\203A" \/ "";/', $css));
        $this->assertSame(0, preg_match('/\.classification-levels li \+ li::before[^{]*\{[^}]*2192/', $css));
        $this->assertSame(1, preg_match('/\.group-levels li \+ li::before \{[^}]*content: "\\\\2192" \/ "";/', $css));
    }

    public function testWaccamawDwarfIsExplainedFromTheTraitsDescription(): void
    {
        $text = self::oneLine(strip_tags($this->send('GET', '/about')->body()));

        $this->assertTrue(str_contains(
            $text,
            'WDwarf (Waccamaw Dwarf): The only proven dwarf in Sarracenia so far. It comes from Flava Atropurpurea Waccamaw, which is heterozygous for it.'
        ));
    }

    public function testAnAdminsChangeToTheListsShowsOnAbout(): void
    {
        // As Admin > Lists would: a variety renamed, one retired, a trait given another species, a description changed.
        $this->db->run("UPDATE option_items SET label = 'Big Leaf' WHERE system_key = 'flava_maxima'");
        $this->db->run("UPDATE option_items SET is_active = 0 WHERE system_key = 'minor_okefenokeensis'");
        $this->db->run(
            "INSERT INTO trait_species (trait_item_id, species_item_id)
             SELECT t.id, s.id
             FROM option_items t JOIN option_lists tl ON tl.id = t.list_id AND tl.system_key = 'traits',
                  option_items s JOIN option_lists sl ON sl.id = s.list_id AND sl.system_key = 'species'
             WHERE t.system_key = 'lidless' AND s.system_key = 'oreophila'"
        );
        $this->db->run("UPDATE option_items SET description = 'Dwarf from Waccamaw.' WHERE system_key = 'waccamaw_dwarf'");

        $text = self::oneLine(strip_tags(self::classificationSection($this->send('GET', '/about')->body())));

        $this->assertTrue(str_contains($text, 'Cuprea, Big Leaf, Ornata'));
        $this->assertTrue(str_contains($text, 'Minor Varieties: Minor.'));
        $this->assertTrue(str_contains($text, 'Oreophila No varieties listed. Traits currently listed: Lidless'));
        $this->assertTrue(str_contains($text, 'WDwarf (Waccamaw Dwarf): Dwarf from Waccamaw.'));

        // A retired WDwarf is not explained.
        $this->db->run("UPDATE option_items SET is_active = 0 WHERE system_key = 'waccamaw_dwarf'");
        $this->assertFalse(str_contains($this->send('GET', '/about')->body(), 'Dwarf from Waccamaw.'));
    }

    public function testWhoRunsTheRegistrySaysTheCommunityHelpsRunIt(): void
    {
        $text = self::oneLine(strip_tags($this->send('GET', '/about')->body()));

        $this->assertTrue(str_contains($text, 'it cannot be run by one person'));
        $this->assertTrue(str_contains($text, 'the community helps moderate it, keep it running and keep its information correct.'));
    }

    public function testTheNumbersOnAboutAreTheSettings(): void
    {
        $page = self::oneLine($this->send('GET', '/about')->body());

        // The defaults: the guidelines of D84, the approval rule of D86, accounts approved (D202).
        $this->assertTrue(str_contains($page, 'held in at least 3 collections'));
        $this->assertTrue(str_contains($page, 'from at least 2 growers'));
        $this->assertTrue(str_contains($page, 'at least 3 public photos'));
        $this->assertTrue(str_contains($page, 'two different Moderators (the first approves, a second confirms), or by one Admin.'));
        $this->assertTrue(str_contains($page, 'A site Admin looks at each new account'));

        $changed = $this->app(null, [
            'evidence' => ['cultivar' => ['collections' => 1, 'report_growers' => 4, 'photos' => 1]],
            'review'   => ['registered_cultivar' => ['moderator_approvals' => 1, 'admin_alone' => false]],
            'accounts' => ['approve_new' => false],
        ]);
        $page = self::oneLine($changed->handle(new \SarrSelectReg\Core\Request('GET', '/about'))->body());

        $this->assertTrue(str_contains($page, 'held in at least 1 collection,'), 'One is said in the singular.');
        $this->assertTrue(str_contains($page, 'from at least 4 growers'));
        $this->assertTrue(str_contains($page, 'at least 1 public photo.'));
        $this->assertTrue(str_contains($page, 'It is approved by one Moderator.'));
        $this->assertTrue(str_contains($page, 'You are signed in at once.'));
        $this->assertFalse(str_contains($page, 'A site Admin looks at each new account'));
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

    /** The "How plants are classified" card of the page. */
    private static function classificationSection(string $page): string
    {
        $section = substr($page, (int) strpos($page, '<h2>How plants are classified</h2>'));

        return substr($section, 0, (int) strpos($section, '</section>'));
    }

    /** The text with every run of spaces and line breaks as one space, so a wrapped sentence can be looked for. */
    private static function oneLine(string $html): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $html));
    }
}
