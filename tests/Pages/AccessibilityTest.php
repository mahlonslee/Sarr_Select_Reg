<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Pages;

use Dom\Element;
use Dom\HTMLDocument;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\ShowMore;
use SarrSelectReg\Corrections\CorrectionTarget;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Tests\GrowerSheets\MadeUpSheet;

/**
 * What a keyboard or a screen reader needs from every page (D149 choices 15
 * and 16; docs/ACCESSIBILITY.md), as far as it can be read from the HTML:
 *
 *  - the page's language, a "Skip to content" link first, one main part;
 *  - one main heading, and no heading level jumped over on the way down;
 *  - a text for every picture (an empty one marks a decoration);
 *  - a label for every form field, and a name for every link and button;
 *  - a name for every column heading of a table (axe's empty-table-header);
 *  - no id used twice (a label finds its field by id).
 *
 * The pages are the real templates, drawn for a visitor, a grower, a
 * Moderator and an Admin, with one record of each kind. What the eye and the
 * keyboard must judge (the focus outline, the order of the Tab key) is not
 * tested here.
 */
final class AccessibilityTest extends ControllerTestCase
{
    /** Pages everyone may open. */
    private const PUBLIC_PAGES = [
        '/', '/about', '/privacy', '/sign-in', '/register', '/growers', '/growers/2', '/crosses', '/crosses/DC-000001',
        '/seed-crosses/SC-000001', '/growouts/GO-000001', '/plants', '/plants/SARR-000001', '/copies/1',
        '/photos/1/view', '/classification',
    ];

    /** Pages of a signed-in grower: their own lists and every form they fill in. */
    private const GROWER_PAGES = [
        '/', '/account', '/my/collection', '/my/requests', '/crosses/new', '/crosses/DC-000001/edit',
        '/crosses/DC-000001/seed-crosses/new', '/seed-crosses/SC-000001/edit', '/seed-crosses/SC-000001/growouts/new',
        '/growouts/GO-000001', '/growouts/GO-000001/edit', '/growouts/GO-000001/plants/new',
        '/growouts/GO-000001/reports/new', '/growouts/GO-000001/photos/new', '/plants/new', '/plants/SARR-000001',
        '/plants/SARR-000001/edit', '/plants/SARR-000001/requests/new', '/copies/1', '/copies/1/edit',
        '/copies/1/reports/new', '/copies/1/photos/new', '/copies/1/receipts/new', '/copies/1/receipts/1/edit',
        '/photos/1/view', '/photos/1/edit', '/my/suggestions', '/corrections/1',
        // The plant's edit form opened with "Make this change": the banner above the form (D162).
        '/plants/SARR-000001/edit?suggestion=1',
    ];

    /**
     * Pages of suggested corrections (D162), for a member who cannot edit the records: the form and
     * the suggestion they made in setUp(). Its creator ($grower) and a Moderator see it with the forms to decide.
     */
    private const SUGGESTER_PAGES = [
        '/corrections/new?kind=plant&id=1', '/corrections/new?kind=growout&id=1', '/corrections/1', '/my/suggestions',
        // The member who asked for a stage in setUp(): their open request in the table of My requests.
        '/my/requests', '/plants/SARR-000002', '/requests/1',
    ];

    private const MODERATOR_PAGES = [
        '/reviews', '/plants/SARR-000001/icps', '/plants/SARR-000001', '/growouts/GO-000001', '/corrections/1', '/my/suggestions',
        '/plants/SARR-000001/edit?suggestion=1',
    ];

    private const ADMIN_PAGES = [
        '/admin', '/admin/users', '/admin/change-log', '/admin/backups', '/admin/settings', '/admin/fields',
        '/admin/fields/plant', '/admin/fields/plant/new', '/admin/lists', '/admin/classification-names', '/admin/classification-names/1',
        // An import in progress, from setUp(); importing is for Admins until one opens it (D235).
        '/my/collection/import', '/my/collection/import/columns', '/my/collection/import/check', '/my/collection/import/confirm',
    ];

    public function setUp(): void
    {
        parent::setUp();

        // A plant with a copy in $grower's collection, a loss, a report and a photo, so no section is empty.
        $plant = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
        // Its makeup filled in, so the Makeup card, its bar and the class pill are on the page (species 2 and 3 of the list),
        // and two traits, so the Traits card and a trait pill are too (the trait list's choices are 10 to 13).
        $this->app()->plantService()->update($this->grower, $plant->id, [
            'name' => 'Big Red', 'makeup' => ['class' => 'simple_hybrid', 'rows' => [
                ['species' => '2', 'variety' => '', 'percent' => '50'], ['species' => '3', 'variety' => '', 'percent' => '37.5'],
            ]],
            'traits' => [10 => 'shows', 11 => 'possible_50'],
        ], []);
        // A later receipt, so the record's page has its table and its edit form can be opened (D159).
        $this->app()->laterReceiptService()->add($this->grower, 1, [
            'received_date' => ['year' => '2025', 'month' => '3'], 'received_as' => 'division', 'from_name' => 'Bog Nursery',
        ]);
        $this->db->insert('photos', [
            'entity_type' => 'grower_copy', 'entity_id' => 1, 'file_name' => md5('photo'), 'width' => 800, 'height' => 600,
            'is_public' => 1, 'view_count' => 0, 'uploaded_by' => $this->grower->id, 'created_at' => '2020-01-01 00:00:00',
        ]);
        // An open stage request, so the Reviews queue and My requests draw their tables (D190): a second plant
        // of $grower's, made a Select with a clone name, asked for Cultivar by $otherGrower.
        $select = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Tall One', 'clone_name' => 'Tall One'], []);
        $this->app()->plantStageService()->change($this->admin, $select->id, 'select', 'Set up for the test');
        $this->app()->stageRequestService()->ask($this->otherGrower, $select->id, 'Grown widely.', '');
        // A suggested correction to the plant, by a member who cannot edit it, so its page and the lists have a row.
        $this->app()->correctionService()->suggest(
            $this->otherGrower, CorrectionTarget::Plant, $plant->id, 'name', 'Big Red Sunset', 'The label on the pot says so.'
        );
        $this->startImport();
    }

    public function tearDown(): void
    {
        MadeUpSheet::cleanUp();
        parent::tearDown();
    }

    /** An Admin's import with a row of each kind: ready, a possible duplicate, one with a problem and one with a remark. */
    private function startImport(): void
    {
        $imports = $this->app()->sheetImportService();
        $imports->upload($this->admin, MadeUpSheet::upload(MadeUpSheet::csv([
            ['Name', 'Date', 'Notes'], ['Bog Star', '2024', 'Tall.'], ['Big Red', '', ''], ['', '2024', ''], ['Fen Light', 'last spring', ''],
        ])));
        $draft = $imports->draftOf($this->admin) ?? $this->fail('The import did not start.');
        $imports->matchColumns($this->admin, $draft, ['A' => 'name', 'B' => 'acquired_date', 'C' => 'notes'], false, 'public');
    }

    public function testEveryPageAVisitorSeesIsBuiltForKeyboardAndScreenReader(): void
    {
        foreach (self::PUBLIC_PAGES as $path) {
            $this->assertPageIsAccessible($path, null);
        }
    }

    public function testEveryPageAGrowerSeesIsBuiltForKeyboardAndScreenReader(): void
    {
        foreach (self::GROWER_PAGES as $path) {
            $this->assertPageIsAccessible($path, $this->grower);
        }
    }

    public function testThePagesOfSuggestedCorrectionsAreBuiltForKeyboardAndScreenReader(): void
    {
        foreach (self::SUGGESTER_PAGES as $path) {
            $this->assertPageIsAccessible($path, $this->otherGrower);
        }
    }

    public function testThePagesOfModeratorsAndAdminsAreBuiltForKeyboardAndScreenReader(): void
    {
        foreach (self::MODERATOR_PAGES as $path) {
            $this->assertPageIsAccessible($path, $this->moderator);
        }
        foreach (self::ADMIN_PAGES as $path) {
            $this->assertPageIsAccessible($path, $this->admin);
        }
    }

    public function testTheErrorPagesAreBuiltTheSameWay(): void
    {
        $this->assertPageIsAccessible('/no-such-page', null, 404);
        $this->assertPageIsAccessible('/admin', $this->grower, 403);
    }

    public function testEveryColumnOfMyCollectionHasAHeadingName(): void
    {
        $page = HTMLDocument::createFromString($this->send('GET', '/my/collection', $this->grower)->body(), LIBXML_NOERROR);

        $headings = $page->querySelectorAll('table th');
        $this->assertTrue($headings->length > 0, 'The table is drawn: the grower holds a plant.');
        foreach ($headings as $heading) {
            $this->assertTrue(trim($heading->textContent) !== '', 'A screen reader names every column; the last one is "Actions".');
        }
    }

    public function testTheReviewQueueNamesEveryColumnWhileARequestIsOpen(): void
    {
        $page = HTMLDocument::createFromString($this->send('GET', '/reviews', $this->moderator)->body(), LIBXML_NOERROR);

        $this->assertTrue(str_contains((string) $page->querySelector('main')?->textContent, 'Request 1'), 'The request from setUp() is listed.');
        $last = $page->querySelector('main table th:last-child');
        $this->assertSame('Notes', trim((string) $last?->textContent), 'The last column is named for a screen reader only.');
    }

    public function testThePhonesMenuButtonComesBeforeWhatItOpens(): void
    {
        // On a phone the header is one row, the site's name and "Menu"; the button opens the tools and the
        // main menu (D190). Before them in the page, so the Tab key goes on into what it opened.
        $page = HTMLDocument::createFromString($this->send('GET', '/about', $this->grower)->body(), LIBXML_NOERROR);

        $button = $page->querySelector('[data-menu-toggle]');
        $this->assertSame('header-tools main-nav', $button?->getAttribute('aria-controls'));
        $tools = $page->getElementById('header-tools');
        $this->assertTrue($tools !== null && $tools->querySelector('[data-account-menu]') !== null, 'The member\'s menu is in the panel.');
        $this->assertTrue($tools->querySelector('[data-theme-toggle]') !== null, 'So is the theme button.');
        $this->assertTrue(
            ($button->compareDocumentPosition($tools) & \Dom\Node::DOCUMENT_POSITION_FOLLOWING) !== 0,
            'The button comes first.'
        );
        $script = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/js/menu.js');
        $this->assertTrue(str_contains($script, "getAttribute('aria-controls') || '').split("), 'menu.js opens every part it names.');
    }

    public function testTheSkipLinkIsTheFirstLinkAndLeadsToTheMainPart(): void
    {
        $page = HTMLDocument::createFromString($this->send('GET', '/plants')->body(), LIBXML_NOERROR);

        $first = $page->querySelector('body a, body button, body input, body select, body textarea');
        $this->assertTrue($first !== null && $first->getAttribute('href') === '#main', 'Nothing can take the focus before the skip link.');
        $this->assertSame('Skip to content', trim($first->textContent));

        $main = $page->getElementById('main');
        $this->assertTrue($main !== null && $main->localName === 'main');
        $this->assertSame('-1', $main->getAttribute('tabindex'), 'So the focus moves there, not only the view.');
    }

    public function testEachShowMoreLinkSaysWhichSectionItIsFor(): void
    {
        // Twelve losses on the Growout: one "Show more". The names of all a page's links must differ.
        foreach (range(1, 12) as $day) {
            $this->db->insert('growout_losses', [
                'growout_id' => $this->growout->id, 'loss_date' => sprintf('2026-03-%02d', $day), 'lost' => 1,
                'note' => 'Damping off', 'created_by' => $this->grower->id, 'created_at' => '2026-04-01 00:00:00',
            ]);
        }
        $page = $this->send('GET', '/growouts/GO-000001')->body();
        $this->assertTrue(str_contains($page, 'aria-label="Show 2 more losses"'));
        $this->assertTrue(str_contains($page, '>Show 2 more</a>'), 'The words on the screen are the start of the name.');

        // A name of two words, and one the template words itself.
        $view = $this->app()->view();
        $link = ['path' => '/x', 'query' => []];
        $twoWords = $view->partial('partials/show-more', ['more' => new ShowMore('plant_photos', 24, 1, 30), 'moreLink' => $link]);
        $this->assertTrue(str_contains($twoWords, 'aria-label="Show 6 more plant photos"'));
        $ownWords = $view->partial('partials/show-more', [
            'more' => new ShowMore('family', 12, 1, 40), 'moreLink' => $link, 'what' => 'relatives',
        ]);
        $this->assertTrue(str_contains($ownWords, 'aria-label="Show 12 more relatives"'));
    }

    public function testAFieldsHintAndErrorAreReadWithItsLabel(): void
    {
        $field = $this->app()->view()->partial('partials/form-field', [
            'name' => 'email', 'label' => 'Email', 'help' => 'Never shown.', 'error' => 'Enter an email address.',
        ]);

        $this->assertTrue(str_contains($field, 'aria-describedby="field-email-help field-email-error"'));
        $this->assertTrue(str_contains($field, 'id="field-email-help"') && str_contains($field, 'id="field-email-error"'));
        $this->assertTrue(str_contains($field, 'aria-invalid="true"'));

        $plain = $this->app()->view()->partial('partials/form-field', ['name' => 'email', 'label' => 'Email']);
        $this->assertFalse(str_contains($plain, 'aria-describedby'), 'Nothing to point at, so no pointer.');
    }

    public function testAMessageIsAnnouncedAndAnErrorAtOnce(): void
    {
        // One App, so the page is drawn with the session the messages were left in.
        $app = $this->app();
        $app->flash()->info('Nothing was changed.');
        $app->flash()->error('That did not work.');
        $page = self::oneLine($app->handle(new Request('GET', '/about'))->body());

        $this->assertTrue(str_contains($page, 'class="flash flash--info" role="status">Nothing was changed.'), 'A plain message, in no warning colour.');
        $this->assertTrue(str_contains($page, 'class="flash flash--error" role="alert">That did not work.'));
    }

    /** Open $path as $user and check everything the class comment lists. */
    private function assertPageIsAccessible(string $path, ?\SarrSelectReg\Users\User $user, int $status = 200): void
    {
        // An address with a query (/corrections/new?kind=plant&id=1) is sent as the browser sends it.
        [$route, $queryText] = explode('?', $path, 2) + [1 => ''];
        parse_str($queryText, $query);
        $response = $this->send('GET', $route, $user, [], $query);
        $where = $path . ($user === null ? ' (visitor)' : " ({$user->displayName})");
        $this->assertSame($status, $response->status(), $where);

        $page = HTMLDocument::createFromString($response->body(), LIBXML_NOERROR);

        $this->assertSame('en', $page->documentElement?->getAttribute('lang'), "$where: the page's language");
        $this->assertSame(1, $page->querySelectorAll('main')->length, "$where: one main part");
        $this->assertSame(1, $page->querySelectorAll('h1')->length, "$where: one main heading");
        $this->assertTrue($page->querySelector('main h1') !== null, "$where: the main heading is in the main part");

        $this->assertHeadingsGoDownOneLevelAtATime($page, $where);
        $this->assertIdsAreUsedOnce($page, $where);

        foreach ($page->querySelectorAll('img') as $picture) {
            $this->assertTrue($picture->hasAttribute('alt'), "$where: a picture without alt: " . $picture->getAttribute('src'));
        }
        foreach ($page->querySelectorAll('input, select, textarea') as $field) {
            if (!in_array($field->getAttribute('type'), ['hidden', 'submit', 'button'], true)) {
                $this->assertTrue(self::hasLabel($page, $field), "$where: a field without a label: " . self::describe($field));
            }
        }
        foreach ($page->querySelectorAll('a[href], button, summary') as $control) {
            $this->assertTrue(self::nameOf($control) !== '', "$where: a link or button without a name: " . self::describe($control));
        }
        foreach ($page->querySelectorAll('th') as $heading) {
            $this->assertTrue(trim($heading->textContent) !== '', "$where: a column heading without a name.");
        }
        foreach ($page->querySelectorAll('iframe, [tabindex]') as $element) {
            $this->assertTrue((int) $element->getAttribute('tabindex') <= 0, "$where: a tabindex above 0 changes the order of the Tab key.");
        }
    }

    private function assertHeadingsGoDownOneLevelAtATime(HTMLDocument $page, string $where): void
    {
        $previous = 0;
        foreach ($page->querySelectorAll('h1, h2, h3, h4, h5, h6') as $heading) {
            $level = (int) substr($heading->localName, 1);
            $this->assertTrue(
                $level <= $previous + 1,
                "$where: heading \"" . trim($heading->textContent) . "\" is level $level after level $previous."
            );
            $previous = $level;
        }
    }

    private function assertIdsAreUsedOnce(HTMLDocument $page, string $where): void
    {
        $seen = [];
        foreach ($page->querySelectorAll('[id]') as $element) {
            $id = $element->getAttribute('id');
            $this->assertFalse(isset($seen[$id]), "$where: the id \"$id\" is used twice.");
            $seen[$id] = true;
        }
    }

    /** A field is labelled by a label around it, a label "for" its id, or a name of its own. */
    private static function hasLabel(HTMLDocument $page, Element $field): bool
    {
        if (trim((string) $field->getAttribute('aria-label')) !== '' || $field->hasAttribute('aria-labelledby')) {
            return true;
        }
        if ($field->closest('label') !== null) {
            return true;
        }
        $id = (string) $field->getAttribute('id');
        if ($id === '') {
            return false;
        }
        foreach ($page->querySelectorAll('label[for]') as $label) {
            if ($label->getAttribute('for') === $id && trim($label->textContent) !== '') {
                return true;
            }
        }

        return false;
    }

    /** What a screen reader calls a link or button: its aria-label, else its text and its pictures' texts. */
    private static function nameOf(Element $control): string
    {
        $name = trim((string) $control->getAttribute('aria-label'));
        if ($name !== '') {
            return $name;
        }
        $name = trim($control->textContent);
        foreach ($control->querySelectorAll('img[alt]') as $picture) {
            $name .= trim((string) $picture->getAttribute('alt'));
        }

        return $name;
    }

    /** The text with every run of spaces and line breaks as one space, so an element written over two lines can be looked for. */
    private static function oneLine(string $html): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $html));
    }

    private static function describe(Element $element): string
    {
        return '<' . $element->localName . ' name="' . $element->getAttribute('name') . '" href="' . $element->getAttribute('href') . '">';
    }
}
