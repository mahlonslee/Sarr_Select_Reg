<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Crosses;

use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Crosses\DirectionalCross;

/**
 * The generation of a Directional Cross (D230): recording and changing it, and
 * how its pages and its form show it. The sample cross is DC-1, S. flava × S. purpurea.
 */
final class CrossGenerationTest extends ControllerTestCase
{
    private const PARENTS = ['pod_parent' => 'S. flava', 'pollen_parent' => 'S. purpurea'];

    public function testACrossStartsWithNoneAndItsPageSaysNothing(): void
    {
        $this->assertSame(null, $this->cross->generation);
        $this->assertFalse(str_contains($this->send('GET', $this->cross->path())->body(), '<dt>Generation</dt>'));
    }

    public function testItIsRecordedThroughTheFormAndShownOnTheThreeCrossPages(): void
    {
        $response = $this->send('POST', '/crosses/new', $this->grower, [
            'pod_parent' => 'Leucophylla Covington', 'pollen_parent' => 'Elvis Wilkerson', 'generation' => 'bc1', 'backcross_to' => 'pod',
        ]);
        $this->assertRedirect($response, '/crosses/DC-000002');
        $this->assertTrue(str_contains($this->send('GET', '/crosses/DC-000002')->body(), '<dd>Backcross (BC1) to Leucophylla Covington</dd>'));

        $this->update(['generation' => 'f1']);
        foreach ([$this->cross->path(), $this->seedCross->path(), $this->growout->path()] as $path) {
            $body = $this->send('GET', $path)->body();
            $this->assertTrue((bool) preg_match('#<dt>Generation</dt>\s*<dd>F1</dd>#', $body), $path);
        }
    }

    public function testChangesAreLoggedInWords(): void
    {
        $this->assertTrue($this->update(['generation' => 'bc1', 'backcross_to' => 'pollen']));
        $this->assertFalse($this->update(['generation' => 'bc1', 'backcross_to' => 'pollen']), 'The same again changes nothing.');
        // No longer a backcross: the side goes in the same save, and is logged.
        $this->update(['generation' => 'f2', 'backcross_to' => 'pollen']);

        $this->assertSame([
            ['generation', null, 'Backcross 1 (BC1)'],
            ['backcross_to', null, 'Pollen parent'],
            ['generation', 'Backcross 1 (BC1)', 'F2'],
            ['backcross_to', 'Pollen parent', null],
        ], $this->logged());
    }

    public function testABackcrossNeedNotSayWhichParent(): void
    {
        $this->update(['generation' => 'bc3_or_later']);

        $this->assertSame('Backcross 3 or later', $this->find()->generationLine());
    }

    public function testAValueThatIsNotAChoiceIsRefusedBesideItsField(): void
    {
        $error = $this->assertThrows(ValidationException::class, fn () => $this->update(['generation' => 'f9']));
        $this->assertSame(['generation'], array_keys($error->errors()));
        $error = $this->assertThrows(ValidationException::class, fn () => $this->update(['generation' => 'bc1', 'backcross_to' => 'both']));
        $this->assertSame(['backcross_to'], array_keys($error->errors()));

        $page = $this->send('POST', $this->cross->path() . '/edit', $this->grower, self::PARENTS + ['generation' => 'f9']);
        $this->assertSame(422, $page->status());
        $this->assertTrue(str_contains($page->body(), 'id="field-generation-error"'));
    }

    public function testMakingItASelfTakesAwayOnlyWhichParent(): void
    {
        $this->update(['generation' => 'bc1', 'backcross_to' => 'pod']);
        $this->update(['generation' => 'bc1', 'backcross_to' => 'pod', 'is_self' => true]);

        $self = $this->find();
        $this->assertTrue($self->isSelf);
        $this->assertSame('Backcross 1 (BC1)', $self->generationLine());
    }

    public function testItStaysWhenAParentChangesAndThePageAsksToCheckIt(): void
    {
        $this->update(['generation' => 'f1']);
        $edit = $this->cross->path() . '/edit';
        $note = 'The parents changed, and the generation is still F1.';

        $saved = $this->follow($edit, ['pod_parent' => 's.  FLAVA', 'pollen_parent' => 'S. purpurea', 'generation' => 'f1']);
        $this->assertFalse(str_contains($saved, $note), 'The same name written otherwise is no other parent.');

        $saved = $this->follow($edit, ['pod_parent' => 'S. alata', 'pollen_parent' => 'S. purpurea', 'generation' => 'f1']);
        $this->assertTrue(str_contains($saved, $note));
        $this->assertSame('F1', $this->find()->generationLine());

        $saved = $this->follow($edit, ['pod_parent' => 'S. minor', 'pollen_parent' => 'S. purpurea', 'generation' => 'f2']);
        $this->assertFalse(str_contains($saved, 'The parents changed'), 'Changed together: nothing to check.');
    }

    public function testTheEditFormKeepsTheChoicesAndMarksTheBackcrossesForTheScript(): void
    {
        $this->update(['generation' => 'bc2', 'backcross_to' => 'pollen']);

        $form = $this->send('GET', $this->cross->path() . '/edit', $this->grower)->body();
        $this->assertTrue(str_contains($form, '<option value="bc2" data-backcross selected>Backcross 2 (BC2)</option>'));
        $this->assertTrue(str_contains($form, '<option value="pollen" selected>Pollen parent</option>'));
        $this->assertTrue(str_contains($form, 'data-no-two-parents name="is_self"'));
        $this->assertTrue(str_contains($form, 'js/generation.js'));
    }

    /**
     * Save the sample cross with its own parents and these values.
     *
     * @param array<string, mixed> $values
     */
    private function update(array $values): bool
    {
        return $this->app()->directionalCrossService()->update($this->grower, $this->cross->id, $values + self::PARENTS, []);
    }

    private function find(): DirectionalCross
    {
        return $this->app()->directionalCrossRepository()->find($this->cross->id) ?? $this->fail('The cross is there.');
    }

    /**
     * Send the edit form and give what the next page would flash.
     *
     * @param array<string, string> $values
     */
    private function follow(string $path, array $values): string
    {
        $app = $this->app($this->grower);
        $values['_csrf'] = $app->csrf()->token();
        $this->assertRedirect($app->handle(new \SarrSelectReg\Core\Request('POST', $path, [], $values, [], '', false, ['User-Agent' => self::BROWSER])), $this->cross->path());

        return $app->handle(new \SarrSelectReg\Core\Request('GET', $this->cross->path(), [], [], [], '', false, ['User-Agent' => self::BROWSER]))->body();
    }

    /** @return list<array{string, ?string, ?string}> field, old and new value of each logged edit of the generation */
    private function logged(): array
    {
        return array_map('array_values', $this->db->fetchAll(
            "SELECT field, old_value, new_value FROM change_log
              WHERE entity_type = 'directional_cross' AND field IN ('generation', 'backcross_to') ORDER BY id"
        ));
    }
}
