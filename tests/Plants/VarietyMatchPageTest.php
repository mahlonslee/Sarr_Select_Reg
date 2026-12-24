<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Fields\OptionList;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\VarietyMatchAdminController;
use SarrSelectReg\Plants\VarietyMatchRow;
use SarrSelectReg\Plants\VarietyMatchService;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * Admin > Varieties from names (D195): what is proposed, and that nothing is
 * set without the Admin's tick; setting, striking, proposing again, and the
 * change log. The plants are added by $grower, so the Admin's change of them
 * carries the reason.
 */
final class VarietyMatchPageTest extends ControllerTestCase
{
    private const PAGE = '/admin/variety-matches';

    public function testThePageProposesAVarietyFromTheNameAndListsTheUnclearOnes(): void
    {
        $rubricorpora = $this->plant('Flava Rubricorpora', ['flava' => '100']);
        $twoNamed = $this->plant('Flava Cuprea × Flava Ornata', ['flava' => '100']);
        $this->plant('Sarracenia flava', ['flava' => '100']);
        $this->plant('Leucophylla Tarnok', ['leucophylla' => '100']);

        $page = $this->send('GET', self::PAGE, $this->admin)->body();

        $this->assertTrue(str_contains($page, '<h2>Proposals (1)</h2>'));
        $this->assertTrue(str_contains($page, '<strong>Flava var. Rubricorpora</strong>'));
        $this->assertTrue(str_contains($page, 'name="choice[' . $this->key($rubricorpora, 'flava', 'flava_rubricorpora') . ']"'));
        $this->assertTrue(str_contains($page, '<h2>Names to settle by hand (1)</h2>'));
        $this->assertTrue(str_contains($page, $twoNamed->code()));
        $this->assertTrue(str_contains($page, 'The name names more than one variety of Flava: Cuprea, Ornata.'));
        $this->assertTrue(str_contains($this->send('GET', '/admin', $this->admin)->body(), 'Varieties from names'), 'Admin home links it.');
    }

    public function testAVarietyNamedForOneParentOnlyIsLeftToSettleByHand(): void
    {
        $plant = $this->plant('Flava Goldie x Flava Ornata BV', ['flava' => '100']);

        $page = $this->send('GET', self::PAGE, $this->admin)->body();
        $this->assertTrue(str_contains($page, '<h2>Proposals (0)</h2>'), 'So "Choose Set for every row shown" cannot tick it.');
        $this->assertTrue(str_contains($page, '<h2>Names to settle by hand (1)</h2>'));
        $this->assertTrue(str_contains(
            $page,
            'The name gives var. Ornata to one side of a cross only: at most 50% of the plant, and its Flava share is 100%. If that is right, split the share.'
        ));

        // Sent anyway, it is not set.
        $done = $this->app()->varietyMatchService()->decide($this->admin, [$this->key($plant, 'flava', 'flava_ornata') => VarietyMatchService::SET]);
        $this->assertSame(['set' => 0, 'struck' => 0, 'gone' => 1], $done);
        $this->assertSame('Flava 100%', $this->makeupLine($plant));
    }

    public function testTheVarietyPartOfTheNameSpeaksForTheWholePlant(): void
    {
        $plant = $this->plant('Goldie x Kimber', ['flava' => '100']);
        $this->db->run('UPDATE plants SET variety = ? WHERE id = ?', ['Ornata', $plant->id]);

        $rows = $this->app()->varietyMatchService()->rows();
        $this->assertSame([1, 0], [count($rows['proposals']), count($rows['unclear'])]);
    }

    public function testNothingIsSetWithoutATick(): void
    {
        $plant = $this->plant('Flava Rubricorpora', ['flava' => '100']);
        $before = $this->changeLogCount();

        $this->assertRedirect($this->send('POST', self::PAGE, $this->admin, ['choice' => [$this->key($plant, 'flava', 'flava_rubricorpora') => '']]), self::PAGE);

        $this->assertSame('Flava 100%', $this->makeupLine($plant));
        $this->assertSame($before, $this->changeLogCount());
    }

    public function testATickedProposalSetsTheVarietyAndIsLoggedWithTheReason(): void
    {
        $plant = $this->plant('Flava Rubricorpora', ['flava' => '100']);

        $this->assertRedirect($this->send('POST', self::PAGE, $this->admin, ['choice' => [$this->key($plant, 'flava', 'flava_rubricorpora') => VarietyMatchService::SET]]), self::PAGE);

        $this->assertSame('Flava var. Rubricorpora 100%', $this->makeupLine($plant));
        $logged = $this->db->fetchAll(
            "SELECT user_id, action, field, old_value, new_value, note FROM change_log WHERE entity_type = 'plant' AND entity_id = ? AND user_id = ? ORDER BY id",
            [$plant->id, $this->admin->id]
        );
        $this->assertSame([
            ['user_id' => $this->admin->id, 'action' => 'edit', 'field' => 'species_share:Flava', 'old_value' => 'no variety', 'new_value' => 'var. Rubricorpora', 'note' => null],
            ['user_id' => $this->admin->id, 'action' => 'moderator_edit', 'field' => null, 'old_value' => null, 'new_value' => null, 'note' => VarietyMatchService::REASON],
        ], $logged);
        $page = $this->send('GET', self::PAGE, $this->admin)->body();
        $this->assertTrue(str_contains($page, '<h2>Proposals (0)</h2>'), 'Set, so no longer proposed.');
        $this->assertSame($this->admin->displayName, $this->app()->plantRepository()->find($plant->id)->updatedByName, 'The plant says who changed it last.');
    }

    public function testBothSharesOfAHybridCanBeSetAtOnce(): void
    {
        $plant = $this->plant('Flava Rubricorpora × Purpurea Venosa', ['flava' => '50', 'purpurea' => '50'], 'simple_hybrid');

        $this->send('POST', self::PAGE, $this->admin, ['choice' => [
            $this->key($plant, 'flava', 'flava_rubricorpora') => VarietyMatchService::SET,
            $this->key($plant, 'purpurea', 'purpurea_venosa')  => VarietyMatchService::SET,
        ]]);

        $this->assertSame('Flava var. Rubricorpora 50%, Purpurea var. Venosa 50%', $this->makeupLine($plant));
        $reasons = "SELECT COUNT(*) FROM change_log WHERE entity_id = ? AND action = 'moderator_edit'";
        $this->assertSame(1, (int) $this->db->fetchValue($reasons, [$plant->id]), 'One reason for the plant.');
    }

    public function testAStruckProposalIsNotMadeAgainUntilAskedFor(): void
    {
        $plant = $this->plant('Cuprea Gold', ['flava' => '100']);
        $key = $this->key($plant, 'flava', 'flava_cuprea');
        $before = $this->changeLogCount();

        $this->send('POST', self::PAGE, $this->admin, ['choice' => [$key => VarietyMatchService::STRIKE]]);

        $this->assertSame('Flava 100%', $this->makeupLine($plant), 'Striking changes no record.');
        $this->assertSame($before, $this->changeLogCount());
        $page = $this->send('GET', self::PAGE, $this->admin)->body();
        $this->assertTrue(str_contains($page, '<h2>Proposals (0)</h2>'));
        $this->assertTrue(str_contains($page, '<h2>Struck (1)</h2>'));
        $this->assertTrue(str_contains($page, 'value="' . $key . '"'));

        // A struck proposal cannot be set by sending its key anyway.
        $this->send('POST', self::PAGE, $this->admin, ['choice' => [$key => VarietyMatchService::SET]]);
        $this->assertSame('Flava 100%', $this->makeupLine($plant));

        $this->assertRedirect($this->send('POST', self::PAGE . '/unstrike', $this->admin, ['key' => $key]), self::PAGE);
        $this->assertTrue(str_contains($this->send('GET', self::PAGE, $this->admin)->body(), '<h2>Proposals (1)</h2>'));
    }

    public function testAProposalThatNoLongerStandsIsLeft(): void
    {
        $plant = $this->plant('Flava Rubricorpora', ['flava' => '100']);
        $key = $this->key($plant, 'flava', 'flava_rubricorpora');
        // Meanwhile the grower records another variety on the share.
        $this->setMakeup($plant, [['flava', 'flava_maxima', '100']]);

        $done = $this->app()->varietyMatchService()->decide($this->admin, [$key => VarietyMatchService::SET, 'not a key' => VarietyMatchService::SET]);

        $this->assertSame(['set' => 0, 'struck' => 0, 'gone' => 2], $done);
        $this->assertSame('Flava var. Maxima 100%', $this->makeupLine($plant));
    }

    public function testOnlyAnAdminMayDecide(): void
    {
        $plant = $this->plant('Flava Rubricorpora', ['flava' => '100']);
        $key = $this->key($plant, 'flava', 'flava_rubricorpora');

        $this->assertThrows(HttpException::class, fn () => $this->app()->varietyMatchService()->decide($this->moderator, [$key => VarietyMatchService::SET]));
        $this->assertThrows(HttpException::class, fn () => $this->app()->varietyMatchService()->unstrike($this->grower, $key));
        $this->assertSame('Flava 100%', $this->makeupLine($plant));
    }

    public function testEachGroupShowsItsFirstRowsAndHasItsOwnSaveButton(): void
    {
        for ($i = 1; $i <= VarietyMatchAdminController::ROWS_SHOWN + 1; $i++) {
            $this->plant('Flava Rubricorpora ' . $i, ['flava' => '100']);
        }
        $this->plant('Cuprea Gold', ['flava' => '100']);

        $page = $this->send('GET', self::PAGE, $this->admin)->body();

        $this->assertTrue(str_contains($page, '<h2>Proposals (52)</h2>'), 'The heading counts every proposal.');
        $this->assertTrue(str_contains($page, '<h3 id="with_species">Species and variety named together (51)</h3>'));
        $this->assertTrue(str_contains($page, '<h3 id="word_alone">The word alone in the name (1)</h3>'));
        $this->assertSame(VarietyMatchAdminController::ROWS_SHOWN + 1, substr_count($page, 'value="set"'), 'The first 50 of the strong group, and the one of the other.');
        $this->assertSame(2, substr_count($page, '>Save these choices</button>'), 'One button at the foot of each group, in one form.');
        $this->assertSame(1, substr_count($page, '<form method="post" action="/admin/variety-matches" class="variety-matches">'));
        $this->assertTrue(str_contains($page, 'href="/admin/variety-matches?with_species=2#with_species"'), 'Show more, for the long group only.');
        $this->assertFalse(str_contains($page, 'word_alone=2'));

        $more = $this->send('GET', self::PAGE, $this->admin, [], ['with_species' => '2'])->body();
        $this->assertSame(VarietyMatchAdminController::ROWS_SHOWN + 2, substr_count($more, 'value="set"'));
    }

    public function testEachGroupOffersToChooseSetOnEveryRowWithTheScript(): void
    {
        $this->plant('Flava Rubricorpora', ['flava' => '100']);

        $page = $this->send('GET', self::PAGE, $this->admin)->body();

        $this->assertTrue(str_contains($page, '<p hidden data-choose-all-show>'), 'Hidden until the script shows it.');
        $this->assertTrue(str_contains($page, 'data-choose-all="set"'));
        $this->assertTrue(str_contains($page, 'js/choose-all.js'));
        $script = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/js/choose-all.js');
        $this->assertFalse(str_contains($script, 'submit'), 'The script only ticks; the Admin still saves.');
    }

    public function testOnAPhoneEachProposalIsABlock(): void
    {
        $plant = $this->plant('Flava Rubricorpora', ['flava' => '100']);

        $page = $this->send('GET', self::PAGE, $this->admin)->body();

        $this->assertTrue(str_contains($page, '<table class="table list-blocks">'));
        $this->assertTrue(str_contains($page, '<td class="list-blocks__title"><a href="/plants/' . $plant->code() . '">'));
        foreach (['Share now', 'Proposed', 'Read from'] as $label) {
            $this->assertTrue(str_contains($page, '<td data-label="' . $label . '">'), $label);
        }
    }

    /**
     * A plant added by $grower with this name and makeup.
     *
     * @param array<string, string> $shares species key => percent
     */
    private function plant(string $name, array $shares, string $class = 'pure_species'): Plant
    {
        $plant = $this->app()->plantService()->createDirect($this->grower, ['no_cross' => true, 'name' => $name], []);
        $rows = [];
        foreach ($shares as $species => $percent) {
            $rows[] = [$species, null, $percent];
        }
        $this->setMakeup($plant, $rows, $class);

        return $plant;
    }

    /** @param list<array{0: string, 1: string|null, 2: string}> $rows species key, variety key, percent */
    private function setMakeup(Plant $plant, array $rows, string $class = 'pure_species'): void
    {
        $formRows = [];
        foreach ($rows as [$species, $variety, $percent]) {
            $formRows[] = [
                'species' => (string) $this->itemId(OptionList::SPECIES, $species),
                'variety' => $variety === null ? '' : (string) $this->itemId(OptionList::VARIETIES, $variety),
                'percent' => $percent,
            ];
        }
        $this->app()->plantService()->update($this->grower, $plant->id, [
            'name' => (string) $plant->name, 'no_cross' => true, 'makeup' => ['class' => $class, 'rows' => $formRows],
        ], []);
    }

    private function key(Plant $plant, string $species, string $variety): string
    {
        return VarietyMatchRow::keyOf($plant->id, $this->itemId(OptionList::SPECIES, $species), $this->itemId(OptionList::VARIETIES, $variety));
    }

    /** The plant's shares: "Flava var. Rubricorpora 50%, Purpurea 50%". */
    private function makeupLine(Plant $plant): string
    {
        $shares = $this->app()->plantMakeupService()->of($plant->id)->shares;

        return implode(', ', array_map(static fn ($share): string => $share->label(), $shares));
    }

    private function changeLogCount(): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM change_log');
    }

    private function itemId(string $listKey, string $systemKey): int
    {
        return (int) $this->db->fetchValue(
            'SELECT i.id FROM option_items i JOIN option_lists l ON l.id = i.list_id WHERE l.system_key = ? AND i.system_key = ?',
            [$listKey, $systemKey]
        );
    }
}
