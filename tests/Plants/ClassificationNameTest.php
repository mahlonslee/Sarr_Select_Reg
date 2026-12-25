<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Plants\ClassificationName;
use SarrSelectReg\Plants\ClassificationNames;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * What others call the site's species, varieties and hybrids (DECISIONS
 * D228): the starting names of migration 0055, what a search text finds, the
 * second species the Plants list can be narrowed to, the pages that show the
 * names, and the Admin's page that keeps them.
 */
final class ClassificationNameTest extends ControllerTestCase
{
    private const PAGE = '/admin/classification-names';

    // ---- The names ------------------------------------------------------------

    public function testTheStartingNamesAreFoundByTheirKeys(): void
    {
        $lines = array_map(
            static fn (ClassificationName $name): string => "{$name->meaning()} = {$name->line()}",
            $this->names()->names
        );
        $this->assertSame([
            'Rubra var. Jonesii = Kew: Sarracenia jonesii, a species',
            'Rubra var. Jonesii = McPherson & Schnell: Sarracenia rubra subsp. jonesii, a subspecies',
            'Rubra var. Alabamensis = Kew: Sarracenia alabamensis, a species',
            'Rubra var. Alabamensis = McPherson & Schnell: Sarracenia rubra subsp. alabamensis, a subspecies',
            'Purpurea var. Rosea = Kew: Sarracenia rosea, a species',
            'Purpurea var. Rosea = Kew: Sarracenia purpurea var. burkii, a synonym of Sarracenia rosea',
            'Flava × Leucophylla = Kew: Sarracenia × moorei',
            'Flava × Leucophylla = Barry Rice: Sarracenia × moorei',
            'Leucophylla × Purpurea = Kew: Sarracenia × mitchelliana',
            'Leucophylla × Purpurea var. Rosea = Barry Rice: Sarracenia × mitchelliana',
        ], $lines);

        // The migration writes the keys out; they are the ones the code gives.
        foreach ($this->db->fetchAll('SELECT name, name_key FROM classification_names') as $row) {
            $this->assertSame(ClassificationName::keyOf((string) $row['name']), $row['name_key']);
        }
    }

    public function testOneNameWrittenManyWaysHasOneKey(): void
    {
        foreach (['Sarracenia × moorei', 'S. x moorei', 'S.xMoorei', '× Moorei', 'xMoorei', '×moorei', '"Moorei"', 'S moorei'] as $name) {
            $this->assertSame('moorei', ClassificationName::keyOf($name), $name);
        }
        foreach (['S. purpurea var. burkii', 'purpurea ssp Burkii', 'Purpurea burkii'] as $name) {
            $this->assertSame('purpurea burkii', ClassificationName::keyOf($name), $name);
        }
        foreach (['', 'S.', '×'] as $name) {
            $this->assertSame('', ClassificationName::keyOf($name), $name);
        }
    }

    public function testASearchTextIsReadAsAWholeNameOrItsLastWords(): void
    {
        $means = fn (string $text): array => array_keys($this->names()->named($text));

        $this->assertSame(['Flava × Leucophylla'], $means('xmoorei'));
        $this->assertSame(['Purpurea var. Rosea'], $means('Burkii'));
        $this->assertSame(['Rubra var. Jonesii'], $means('S. rubra ssp. jonesii'));
        // The sources differ on what S. × mitchelliana is.
        $this->assertSame(['Leucophylla × Purpurea', 'Leucophylla × Purpurea var. Rosea'], $means('S. x mitchelliana'));
        foreach (['moor', 'moorei × flava', 'purpurea', 'x', ''] as $text) {
            $this->assertSame([], $means($text), $text);
        }
    }

    public function testAHybridNameNeedsExactlyItsTwoSpeciesAndTheWholePlant(): void
    {
        $this->assertSame('Sarracenia × moorei (Kew; Barry Rice)', $this->called([['flava', '75'], ['leucophylla', '25']]));
        // The name tied to the plant's own variety goes before the one for the species.
        $this->assertSame('Sarracenia × mitchelliana (Barry Rice)', $this->called([['leucophylla', '50'], ['purpurea_rosea', '50']]));
        $this->assertSame('Sarracenia × mitchelliana (Kew)', $this->called([['leucophylla', '50'], ['purpurea_venosa', '50']]));
        $this->assertSame('Sarracenia × mitchelliana (Kew)', $this->called([['leucophylla', '50'], ['purpurea_rosea', '25'], ['purpurea_venosa', '25']]));
        $this->assertSame('', $this->called([['flava', '50'], ['leucophylla', '25']]), 'A quarter is unknown.');
        $this->assertSame('', $this->called([['flava', '50'], ['leucophylla', '25'], ['minor', '25']]));
        $this->assertSame('', $this->called([['flava', '50'], ['minor', '50']]));
        $this->assertSame('', $this->called([]));
    }

    // ---- The Plants list ---------------------------------------------------------

    public function testASearchForABotanistsNameLeadsToThePlantsItMeans(): void
    {
        $this->plant('Alpha', [['flava', '50'], ['leucophylla', '50']]);
        $this->plant('Beta', [['flava', '50'], ['leucophylla', '25'], ['minor', '25']]);
        $this->plant('Gamma', [['flava', '100']]);
        $flava = $this->item('flava');
        $leucophylla = $this->item('leucophylla');

        $body = $this->send('GET', '/plants', null, [], ['q' => 'S. x moorei', 'class' => 'simple_hybrid'])->body();
        $this->assertTrue(str_contains($body, 'Sarracenia × moorei (Kew; Barry Rice) is another name for Flava × Leucophylla.'));
        $this->assertTrue(str_contains($body, "<a href=\"/plants?species={$flava}&amp;with={$leucophylla}&amp;class=simple_hybrid\">Find by ancestry"));

        $body = $this->send('GET', '/plants', null, [], ['species' => (string) $flava, 'with' => (string) $leucophylla])->body();
        $this->assertTrue(str_contains($body, '1 plant matches: with Flava and Leucophylla, and no other species, in their makeup.'));
        $this->assertTrue((bool) preg_match('#\sAlpha\s#', $body));
        $this->assertTrue(str_contains($body, '<option value="' . $leucophylla . '" selected>× Leucophylla</option>'));

        $body = $this->send('GET', '/plants', null, [], ['q' => 'burkii'])->body();
        $this->assertTrue(str_contains($body, 'href="/plants?species=' . $this->item('purpurea') . '&amp;variety=' . $this->item('purpurea_rosea') . '"'));
    }

    public function testTheSecondSpeciesCanBeAVarietyAndIsIgnoredWithoutAFirst(): void
    {
        $rosea = $this->plant('Alpha', [['leucophylla', '50'], ['purpurea_rosea', '50']]);
        $venosa = $this->plant('Beta', [['leucophylla', '50'], ['purpurea_venosa', '50']]);
        $listed = function (array $values): array {
            $search = $this->app()->plantSearch();
            $filter = $search->filterFrom(array_map('strval', $values));
            $ids = array_map(static fn (Plant $plant): int => $plant->id, $search->plantsListed($filter)['rows']);

            return [$filter->toQuery()['with'] ?? '', $ids];
        };
        $leucophylla = $this->item('leucophylla');
        $purpurea = $this->item('purpurea');
        $roseaId = $this->item('purpurea_rosea');

        $this->assertSame([(string) $purpurea, [$venosa->id, $rosea->id]], $listed(['species' => $leucophylla, 'with' => $purpurea]));
        $this->assertSame([(string) $roseaId, [$rosea->id]], $listed(['species' => $leucophylla, 'with' => $roseaId]));
        $this->assertSame([(string) $leucophylla, [$rosea->id]], $listed(['species' => $purpurea, 'variety' => $roseaId, 'with' => $leucophylla]));
        // No first species, the same species, or no species at all.
        $all = [$venosa->id, $rosea->id];
        $this->assertSame(['', $all], $listed(['with' => $purpurea]));
        $this->assertSame(['', $all], $listed(['species' => $purpurea, 'with' => $roseaId]));
        $this->assertSame(['', $all], $listed(['species' => $purpurea, 'with' => 'x']));
    }

    // ---- The pages ----------------------------------------------------------------

    public function testTheNamesStandOnClassificationAboutAndThePlant(): void
    {
        $plant = $this->plant('Alpha', [['flava', '50'], ['leucophylla', '50']], 'simple_hybrid');
        $this->plant('Beta', [['rubra_jonesii', '100']], 'pure_species');

        $page = $this->send('GET', '/classification')->body();
        $this->assertTrue(str_contains($page, '<p class="classification__names muted small">Kew: Sarracenia jonesii, a species</p>'));
        $this->assertTrue(str_contains($page, '<p class="classification__names muted small">Sarracenia × moorei (Kew; Barry Rice)</p>'));

        $about = $this->send('GET', '/about')->body();
        $this->assertTrue(str_contains($about, 'Rubra var. Jonesii is also called Sarracenia jonesii (Kew), Sarracenia rubra subsp. jonesii (McPherson &amp; Schnell).'));
        $this->assertTrue(str_contains($about, '<h3>Named hybrids</h3>'));

        $this->assertTrue(str_contains($this->send('GET', $plant->path())->body(), 'Flava × Leucophylla is also called Sarracenia × moorei (Kew; Barry Rice).'));

        $this->db->run('DELETE FROM classification_names');
        $this->assertFalse(str_contains($this->send('GET', '/about')->body(), 'Named hybrids'));
        $this->assertFalse(str_contains($this->send('GET', $plant->path())->body(), 'is also called'));
    }

    // ---- The Admin's page ------------------------------------------------------------

    public function testAnAdminAddsChangesAndRemovesAName(): void
    {
        $input = $this->input(['item' => (string) $this->item('minor'), 'with' => (string) $this->item('leucophylla')]);
        $this->assertSame(303, $this->send('POST', self::PAGE, $this->admin, $input)->status());
        $added = $this->names()->named('excellens')['Leucophylla × Minor'][0];
        $this->assertSame('Kew', $added->shortSource());

        $path = self::PAGE . '/' . $added->id;
        $this->assertTrue(str_contains($this->send('GET', self::PAGE, $this->admin)->body(), 'href="' . $path . '"'));
        $this->assertTrue(str_contains($this->send('GET', $path, $this->admin)->body(), 'value="Sarracenia × excellens"'));
        $this->assertSame(303, $this->send('POST', $path, $this->admin, ['note' => 'a hybrid'] + $input)->status());
        // Saved again without a change, which logs nothing.
        $this->send('POST', $path, $this->admin, ['note' => 'a hybrid'] + $input);
        $this->assertSame(303, $this->send('POST', $path . '/remove', $this->admin)->status());
        $this->assertSame([], $this->names()->named('excellens'));

        $words = 'Sarracenia × excellens = Leucophylla × Minor (Kew, Plants of the World Online';
        $this->assertSame([
            ['action' => 'create', 'old_value' => null, 'new_value' => "{$words})"],
            ['action' => 'edit', 'old_value' => "{$words})", 'new_value' => "{$words}; a hybrid)"],
            ['action' => 'delete', 'old_value' => "{$words}; a hybrid)", 'new_value' => null],
        ], $this->db->fetchAll("SELECT action, old_value, new_value FROM change_log WHERE entity_type = 'classification_name' ORDER BY id"));
    }

    public function testEachProblemIsShownAtItsBox(): void
    {
        $flava = (string) $this->item('flava');
        $cases = [
            [['name' => 'S. ×'], ['name']],
            [['source' => ' '], ['source']],
            [['source' => ', Kew'], ['source']],
            [['item' => ''], ['item']],
            [['item' => '999999'], ['item']],
            [['with' => 'x'], ['with']],
            [['with' => (string) $this->item('flava_cuprea')], ['with']],
            // On record already, written another way and with the parents the other way round.
            [['name' => 'S. x Moorei', 'item' => (string) $this->item('leucophylla'), 'with' => $flava,
              'source' => 'Barry Rice, Carnivorous Plant FAQ, 2026-12-22'], ['name']],
        ];
        foreach ($cases as [$change, $fields]) {
            $error = $this->assertThrows(
                ValidationException::class,
                fn () => $this->app()->classificationNameService()->add($this->admin, $change + $this->input(['item' => $flava]))
            );
            $this->assertSame($fields, array_keys($error->errors()), implode(' ', $change));
        }
        $page = $this->send('POST', self::PAGE, $this->admin, $this->input(['item' => $flava, 'source' => '']));
        $this->assertSame(422, $page->status());
        $this->assertTrue(str_contains($page->body(), 'Say who uses this name'));
    }

    public function testOnlyAnAdminMayChangeTheNames(): void
    {
        foreach ([$this->grower, $this->moderator] as $user) {
            $this->assertThrows(HttpException::class, fn () => $this->app()->classificationNameService()->remove($user, 1));
            $this->assertThrows(HttpException::class, fn () => $this->app()->classificationNameService()->add($user, $this->input([])));
        }
        $this->assertSame(10, count($this->names()->names));
    }

    // ---- Helpers -----------------------------------------------------------------------

    private function names(): ClassificationNames
    {
        return $this->app()->classificationNameService()->all();
    }

    /**
     * @param array<string, string> $change
     * @return array<string, string>
     */
    private function input(array $change): array
    {
        return $change + [
            'name' => 'Sarracenia × excellens', 'item' => '', 'with' => '', 'source' => 'Kew, Plants of the World Online', 'note' => '',
        ];
    }

    /**
     * What a plant with these shares is also called.
     *
     * @param list<array{0: string, 1: string}> $shares
     */
    private function called(array $shares): string
    {
        $plant = $this->plant('Any', $shares);

        return ClassificationNames::inWords($this->names()->ofMakeup($this->app()->plantMakeupService()->of($plant->id)));
    }

    /** The id of a species or variety by its fixed key. */
    private function item(string $key): int
    {
        return (int) $this->db->fetchValue(
            "SELECT i.id FROM option_items i JOIN option_lists l ON l.id = i.list_id
              WHERE i.system_key = ? AND l.system_key IN ('species', 'varieties') ORDER BY l.system_key = 'varieties' DESC",
            [$key]
        );
    }

    /** @param list<array{0: string, 1: string}> $shares the key of a species or variety, and its share */
    private function plant(string $name, array $shares, string $class = ''): Plant
    {
        $rows = [];
        foreach ($shares as [$key, $percent]) {
            $id = $this->item($key);
            $speciesId = $this->db->fetchValue('SELECT parent_item_id FROM option_items WHERE id = ?', [$id]);
            $rows[] = $speciesId === null
                ? ['species' => (string) $id, 'variety' => '', 'percent' => $percent]
                : ['species' => (string) $speciesId, 'variety' => (string) $id, 'percent' => $percent];
        }

        return $this->app()->plantService()->createDirect($this->grower, [
            'no_cross' => true, 'name' => $name, 'makeup' => ['class' => $class, 'rows' => $rows],
        ], []);
    }
}
