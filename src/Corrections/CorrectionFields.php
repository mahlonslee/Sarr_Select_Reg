<?php

declare(strict_types=1);

namespace SarrSelectReg\Corrections;

use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Crosses\DirectionalCross;
use SarrSelectReg\Crosses\DirectionalCrossRepository;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Crosses\GrowoutRepository;
use SarrSelectReg\Crosses\GrowoutService;
use SarrSelectReg\Crosses\ParentName;
use SarrSelectReg\Crosses\SeedCross;
use SarrSelectReg\Crosses\SeedCrossRepository;
use SarrSelectReg\Crosses\SeedCrossService;
use SarrSelectReg\Fields\FieldDefinition;
use SarrSelectReg\Fields\FieldRepository;
use SarrSelectReg\Fields\FieldValueService;
use SarrSelectReg\Fields\InputType;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\PlantRepository;
use SarrSelectReg\Plants\PlantService;

/**
 * Which fields a record offers for a suggestion, and each one's value now as
 * text (DECISIONS D162 (3a), (9a)). The one place that knows the field keys:
 *
 * - a built-in field: its key below ('name', 'pod_parent', ...);
 * - a custom field: 'field:<definition id>', for the active, public custom
 *   fields of the record's kind. A private field's value is shown only to the
 *   record's creator, Moderators and Admins, who can edit the record and so
 *   never suggest; it is not offered;
 * - 'other', "Something else": what has no field (a wrong parent link, a
 *   duplicate, a stage, which has its own requests, D82). It has no value.
 *
 * Each field also says how long the suggested value may be: the field's own
 * limit (D162 (8)). A date or a number is suggested as text ("April 2024",
 * "12, not 21"), so it gets the short limit; the edit form checks the value
 * when the change is made.
 *
 * Also reads the record itself (find()), for CorrectionReader and
 * CorrectionService.
 */
final class CorrectionFields
{
    public const OTHER = 'other';
    public const CUSTOM_PREFIX = 'field:';

    /** The longest value for "Something else", a generation, a date, a number or a custom choice. */
    public const OTHER_MAX = 500;
    /** The longest value for a built-in date or count, written out as text. */
    public const SHORT_MAX = 100;

    public function __construct(
        private readonly PlantRepository $plants,
        private readonly DirectionalCrossRepository $crosses,
        private readonly SeedCrossRepository $seedCrosses,
        private readonly GrowoutRepository $growouts,
        private readonly FieldRepository $fieldDefinitions,
        private readonly FieldValueService $fieldValues
    ) {
    }

    /** The record, or null when there is none of that kind and number. */
    public function find(CorrectionTarget $target, int $id): ?CorrectionRecord
    {
        $record = match ($target) {
            CorrectionTarget::Plant            => $this->plants->find($id),
            CorrectionTarget::DirectionalCross => $this->crosses->find($id),
            CorrectionTarget::SeedCross        => $this->seedCrosses->find($id),
            CorrectionTarget::Growout          => $this->growouts->find($id),
        };
        if ($record === null) {
            return null;
        }

        return new CorrectionRecord(
            $target,
            $record->id,
            $record->createdBy,
            $record instanceof Plant && $record->isRemoved(),
            $record
        );
    }

    /**
     * The fields a suggestion may name, in the order the form lists them,
     * "Something else" last.
     *
     * @return list<array{key: string, label: string, value: string, max: int}>
     */
    public function offered(CorrectionRecord $record): array
    {
        $fields = $this->builtIn($record->record);

        $custom = $this->fieldValues->load($record->target->recordType(), $record->id);
        foreach ($this->customFields($record->target) as $definition) {
            $fields[] = [
                'key'   => self::CUSTOM_PREFIX . $definition->id,
                'label' => $definition->label,
                'value' => isset($custom[$definition->key]) ? $this->fieldValues->format($definition, $custom[$definition->key]) : '',
                'max'   => match ($definition->inputType) {
                    InputType::ShortText => InputType::SHORT_TEXT_MAX,
                    InputType::LongText  => InputType::LONG_TEXT_MAX,
                    default              => self::OTHER_MAX,
                },
            ];
        }

        $fields[] = ['key' => self::OTHER, 'label' => 'Something else', 'value' => '', 'max' => self::OTHER_MAX];

        return $fields;
    }

    /**
     * One offered field by its key, or null when the record does not offer it
     * (a key that was never a field, or a custom field since retired or made private).
     *
     * @return array{key: string, label: string, value: string, max: int}|null
     */
    public function field(CorrectionRecord $record, string $key): ?array
    {
        foreach ($this->offered($record) as $field) {
            if ($field['key'] === $key) {
                return $field;
            }
        }

        return null;
    }

    /** The field's value now as text, or null when the record no longer offers that field. */
    public function valueNow(CorrectionRecord $record, string $key): ?string
    {
        return $this->field($record, $key)['value'] ?? null;
    }

    /**
     * The built-in fields of each kind: those its edit form changes, as the
     * record's page words them.
     *
     * @return list<array{key: string, label: string, value: string, max: int}>
     */
    private function builtIn(Plant|DirectionalCross|SeedCross|Growout $record): array
    {
        $field = static fn (string $key, string $label, ?string $value, int $max): array =>
            ['key' => $key, 'label' => $label, 'value' => $value ?? '', 'max' => $max];
        $date = static fn (?PartialDate $date): ?string => $date?->format();
        $count = static fn (?int $number): ?string => $number === null ? null : (string) $number;

        return match (true) {
            $record instanceof Plant => [
                $field('name', 'Name', $record->name, PlantService::NAME_MAX),
                $field('pod_parent', 'Pod parent', $record->podParent(), ParentName::MAX_LENGTH),
                $field('pollen_parent', 'Pollen parent', $record->pollenParent(), ParentName::MAX_LENGTH),
                $field('generation', 'Generation', $record->generationLine(), self::OTHER_MAX),
                $field('picked_date', 'Date picked out or acquired', $date($record->pickedDate), self::SHORT_MAX),
            ],
            $record instanceof DirectionalCross => [
                $field('pod_parent', 'Pod parent', $record->podParent, ParentName::MAX_LENGTH),
                $field('pollen_parent', 'Pollen parent', $record->pollenLabel(), ParentName::MAX_LENGTH),
                $field('generation', 'Generation', $record->generationLine(), self::OTHER_MAX),
            ],
            $record instanceof SeedCross => [
                $field('made_by', 'Made by', $record->madeByUserName ?? $record->madeByName, SeedCrossService::MAKER_NAME_MAX),
                $field('cross_date', 'Cross date', $date($record->crossDate), self::SHORT_MAX),
                $field('harvest_date', 'Harvest date', $date($record->harvestDate), self::SHORT_MAX),
                $field('seed_count', 'Seed count', $count($record->seedCount), self::SHORT_MAX),
            ],
            $record instanceof Growout => [
                $field('grower', 'Grower', $record->growerUserName ?? $record->growerName, GrowoutService::GROWER_NAME_MAX),
                $field('sown_date', 'Sown', $date($record->sownDate), self::SHORT_MAX),
                $field('seeds_sown', 'Seeds sown', $count($record->seedsSown), self::SHORT_MAX),
                $field('germinated', 'Germinated', $count($record->germinated), self::SHORT_MAX),
            ],
        };
    }

    /** @return list<FieldDefinition> the active, public custom fields of the kind, in form order */
    private function customFields(CorrectionTarget $target): array
    {
        return array_values(array_filter(
            $this->fieldDefinitions->forRecordType($target->recordType(), true),
            static fn (FieldDefinition $definition): bool => $definition->isPublic
        ));
    }
}
