<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Corrections;

use SarrSelectReg\Corrections\CorrectionFields;
use SarrSelectReg\Corrections\CorrectionTarget;
use SarrSelectReg\Fields\InputType;
use SarrSelectReg\Fields\RecordType;

/**
 * Which fields a record offers for a suggestion and their values now
 * (DECISIONS D162 (3a), (9a)): the built-in fields of each kind, its active
 * public custom fields, and "Something else".
 */
final class CorrectionFieldsTest extends CorrectionTestCase
{
    public function testEachKindOffersItsBuiltInFieldsAndSomethingElseLast(): void
    {
        $fields = $this->app()->correctionFields();
        $keys = fn (CorrectionTarget $target, int $id): array =>
            array_column($fields->offered($fields->find($target, $id)), 'key');

        $this->assertSame(['name', 'pod_parent', 'pollen_parent', 'generation', 'picked_date', 'other'], $keys(CorrectionTarget::Plant, $this->plant->id));
        $this->assertSame(['pod_parent', 'pollen_parent', 'generation', 'other'], $keys(CorrectionTarget::DirectionalCross, $this->cross->id));
        $this->assertSame(['made_by', 'cross_date', 'harvest_date', 'seed_count', 'other'], $keys(CorrectionTarget::SeedCross, $this->seedCross->id));
        $this->assertSame(['grower', 'sown_date', 'seeds_sown', 'germinated', 'other'], $keys(CorrectionTarget::Growout, $this->growout->id));
    }

    public function testTheValuesNowAreText(): void
    {
        $fields = $this->app()->correctionFields();
        $values = fn (CorrectionTarget $target, int $id): array =>
            array_column($fields->offered($fields->find($target, $id)), 'value', 'key');

        $plant = $values(CorrectionTarget::Plant, $this->plant->id);
        $this->assertSame(['Big Red', 'S. flava', 'S. purpurea', '', '', ''], array_values($plant), 'The parents come from the cross.');
        $this->assertSame(['Gus Grower', '2025', '', '', ''], array_values($values(CorrectionTarget::SeedCross, $this->seedCross->id)));
        $this->assertSame(['Gus Grower', '2026', '20', '10', ''], array_values($values(CorrectionTarget::Growout, $this->growout->id)));

        $record = $fields->find(CorrectionTarget::Plant, $this->plant->id);
        $this->assertSame('Big Red', $fields->valueNow($record, 'name'));
        $this->assertSame(null, $fields->valueNow($record, 'stage'), 'Not a field it offers.');
        $this->assertSame(null, $fields->field($record, 'field:999'));
    }

    public function testActivePublicCustomFieldsAreOfferedWithTheirLimits(): void
    {
        $colour = $this->makeField(RecordType::Plant, 'Lid colour', InputType::ShortText->value);
        $notes = $this->makeField(RecordType::Plant, 'Breeder notes', InputType::LongText->value);
        $private = $this->makeField(RecordType::Plant, 'Where I bought it', InputType::ShortText->value, ['is_public' => false]);
        $plant = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Pale One'], [
            $colour->key => 'Red', $private->key => 'A nursery',
        ]);

        $fields = $this->app()->correctionFields();
        $offered = $fields->offered($fields->find(CorrectionTarget::Plant, $plant->id));
        $custom = array_values(array_filter($offered, static fn (array $f): bool => str_starts_with($f['key'], CorrectionFields::CUSTOM_PREFIX)));
        $this->assertSame(
            [
                ['key' => 'field:' . $colour->id, 'label' => 'Lid colour', 'value' => 'Red', 'max' => InputType::SHORT_TEXT_MAX],
                ['key' => 'field:' . $notes->id, 'label' => 'Breeder notes', 'value' => '', 'max' => InputType::LONG_TEXT_MAX],
            ],
            $custom,
            'A private field is never offered: a suggester could not see its value.'
        );
        $this->assertSame('other', end($offered)['key']);

        // A suggestion about a custom field keeps its label and value then.
        $made = $this->corrections->suggest($this->otherGrower, CorrectionTarget::Plant, $plant->id, 'field:' . $colour->id, 'Dark red', 'Photographed in June.');
        $this->assertSame(['Lid colour', 'Red'], [$made->fieldLabel, $made->valueThen]);
    }
}
