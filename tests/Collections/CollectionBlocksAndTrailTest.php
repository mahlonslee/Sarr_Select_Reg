<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Collections;

use SarrSelectReg\Collections\CopyBreadcrumb;
use SarrSelectReg\Collections\GrowerCopy;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * My collection on a phone and the breadcrumb of a collection record's pages
 * (wave 5, batch X2, DECISIONS D188):
 *
 * - R2-8: My collection is one table that the phone rules of site.css
 *   (.list-blocks, D181) show as one block per plant, with "My record" as
 *   the block's main link.
 * - R2-19: the record and every page under it share one trail,
 *   "My collection › SARR-000001" for the holder and
 *   "Plants › SARR-000001 › Gus Grower’s record" for anyone else
 *   (Collections\CopyBreadcrumb).
 *
 * $plant is SARR-000001, picked out of GO-1 by $grower ("Gus Grower"), which
 * gave $grower copy 1 of it (/copies/1).
 */
final class CollectionBlocksAndTrailTest extends ControllerTestCase
{
    private Plant $plant;
    private GrowerCopy $copy;

    public function setUp(): void
    {
        parent::setUp();
        $this->plant = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
        $this->copy = $this->app()->growerCopyRepository()->findFor($this->plant->id, $this->grower->id);
    }

    /** The breadcrumb line of a page as text, e.g. "My collection › SARR-000001", and its links. */
    private static function trail(string $page): array
    {
        if (preg_match('~<nav class="breadcrumb" aria-label="Breadcrumb">(.*?)</nav>~s', $page, $match) !== 1) {
            return ['text' => '', 'links' => []];
        }
        preg_match_all('~<a href="([^"]+)">~', $match[1], $links);

        return [
            'text'  => trim((string) preg_replace('~\s+~u', ' ', html_entity_decode(strip_tags($match[1])))),
            'links' => $links[1],
        ];
    }

    // ---- My collection (R2-8)

    public function testEachPlantInMyCollectionIsMarkedUpForItsPhoneBlock(): void
    {
        $body = $this->send('GET', '/my/collection', $this->grower)->body();

        $this->assertTrue(str_contains($body, '<table class="table list-blocks list-blocks--thumb collection-list">'), 'One table, desktop and phone alike.');
        $this->assertTrue(str_contains($body, '<td class="nowrap list-blocks__title"><a href="/plants/SARR-000001">SARR-000001</a></td>'));
        $this->assertTrue(
            str_contains($body, '<td class="nowrap list-blocks__main"><a href="/copies/1" aria-label="My record of SARR-000001">My record</a></td>'),
            '"My record" is the block\'s main link, and says which plant to a screen reader.'
        );
        // Nothing recorded yet: the dashes are left out of the block.
        $this->assertSame(2, substr_count($body, '<td class="list-blocks__empty"><span class="muted">—</span></td>'), 'Acquired and Clones listed.');
    }

    public function testRecordedValuesCarryTheirColumnsNameInTheBlock(): void
    {
        $this->app()->growerCopyService()->update($this->grower, $this->copy->id, ['acquired_date' => ['year' => '2024', 'month' => '3']], []);
        $this->app()->growerCopyCloneService()->add($this->grower, $this->copy->id, 'bog bed');

        $body = $this->send('GET', '/my/collection', $this->grower)->body();

        $this->assertTrue(str_contains($body, '<td class="nowrap list-blocks__count" data-label="Acquired">'));
        $this->assertTrue(str_contains($body, '<td class="list-blocks__count" data-label="Clones listed">1</td>'));
        $this->assertFalse(str_contains($body, 'list-blocks__empty'), 'Name, acquired date and clones are all there.');
    }

    public function testTheMainLinkSharesTheTitlesLineOnAPhoneOnly(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/site.css');
        $phone = explode('@media (max-width: 500px)', explode('@media (max-width: 700px)', $css, 2)[1], 2)[0];

        foreach ([
            '.list-blocks thead tr:not(:has(.table__sortable)) {',
            '.list-blocks td.list-blocks__main {',
            '.list-blocks tr:has(.list-blocks__main) td.list-blocks__title {',
            '.list-blocks--thumb td.list-blocks__main {',
        ] as $rule) {
            $this->assertTrue(str_contains($phone, $rule), $rule);
        }
        $this->assertFalse(str_contains(str_replace($phone, '', $css), 'list-blocks__main'), 'Desktop is unchanged.');
    }

    // ---- One trail for a collection record's pages (R2-19)

    public function testTheHoldersTrailStartsFromMyCollection(): void
    {
        $record = self::trail($this->send('GET', '/copies/1', $this->grower)->body());
        $this->assertSame('My collection', $record['text'], 'The heading below names the record itself.');
        $this->assertSame(['/my/collection'], $record['links']);

        foreach (['/copies/1/edit', '/copies/1/receipts/new', '/copies/1/photos/new', '/copies/1/reports/new'] as $path) {
            $trail = self::trail($this->send('GET', $path, $this->grower)->body());
            $this->assertSame('My collection › SARR-000001', $trail['text'], $path);
            $this->assertSame(['/my/collection', '/copies/1'], $trail['links'], "$path: the plant's ID leads back to the holder's record.");
        }
    }

    public function testAnyoneElsesTrailGoesThroughThePlantToTheRecord(): void
    {
        $record = self::trail($this->send('GET', '/copies/1')->body());
        $this->assertSame('Plants › SARR-000001', $record['text'], 'A visitor.');
        $this->assertSame(['/plants', '/plants/SARR-000001'], $record['links']);

        // Photos and notes are added by the holder alone; a Moderator may change the record and its receipts.
        foreach (['/copies/1/edit', '/copies/1/receipts/new'] as $path) {
            $trail = self::trail($this->send('GET', $path, $this->moderator)->body());
            $this->assertSame('Plants › SARR-000001 › Gus Grower’s record', $trail['text'], $path);
            $this->assertSame(['/plants', '/plants/SARR-000001', '/copies/1'], $trail['links'], $path);
        }
    }

    public function testAReportOnAGrowoutKeepsItsOwnTrail(): void
    {
        $trail = self::trail($this->send('GET', '/growouts/GO-000001/reports/new', $this->grower)->body());

        $this->assertSame('GO-000001', $trail['text']);
    }

    public function testAHolderWhoHidesTheirNameIsNotNamedInTheTrail(): void
    {
        $this->app()->growerCopyService()->update($this->grower, $this->copy->id, ['show_holder' => false], []);
        $hidden = $this->app()->growerCopyRepository()->find($this->copy->id);

        $this->assertSame('A member’s record', CopyBreadcrumb::throughRecord($hidden, $this->moderator->id)[2]['label']);
        $this->assertSame('Gus Grower’s record', CopyBreadcrumb::throughRecord($this->copy, null)[2]['label']);
        $this->assertSame(
            [['label' => 'My collection', 'path' => '/my/collection']],
            CopyBreadcrumb::toRecord($hidden, $this->grower->id),
            'The holder always has their own trail.'
        );
    }
}
