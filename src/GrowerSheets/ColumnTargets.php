<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

use SarrSelectReg\Fields\FieldDefinition;
use SarrSelectReg\Fields\FieldValueService;
use SarrSelectReg\Fields\InputType;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Plants\PlantMakeupService;
use SarrSelectReg\Plants\PlantTrait;
use SarrSelectReg\Plants\PlantTraitService;
use SarrSelectReg\Plants\Species;

/**
 * What a column can be matched to on this site: the built-in values of a
 * plant and of a collection record, a share for each species, each trait, and
 * each text field an Admin made for plants. And which of them a heading
 * proposes (proposedFor()).
 *
 * A proposal is only the choice the form starts with; the member sees and can
 * change every one. A heading that could mean two things ("Location": where
 * it grew wild, or a bench) is given no guess.
 */
final class ColumnTargets
{
    public const NAME = 'name';
    public const BREEDER_CODE = 'breeder_code';
    public const POD_PARENT = 'pod_parent';
    public const POLLEN_PARENT = 'pollen_parent';
    public const HYBRID_CLASS = 'class';
    public const GENERATION = 'generation';
    public const FROM_NAME = 'from_name';
    public const DATE_RECEIVED = 'acquired_date';
    public const RECEIVED_AS = 'received_as';
    public const NUMBER_RECEIVED = 'number_received';
    public const NOTES = 'notes';

    private const PLANT = 'The plant';
    private const RECEIVED = 'How you received it';
    private const SPECIES = 'Makeup: share of each species';
    private const TRAITS = 'Traits';
    private const FIELDS = 'Other fields of a plant';

    /** Short forms growers use for a species in a heading, by its fixed key. */
    private const SPECIES_SHORT = [
        'leucophylla' => ['leuco', 'leuc'],
        'psittacina'  => ['psitt', 'psit'],
        'purpurea'    => ['purp'],
        'oreophila'   => ['oreo'],
    ];

    /** The same for a trait. */
    private const TRAIT_SHORT = [
        'anthocyanin_free' => ['antho free', 'anthocyanin free', 'anthofree'],
        'waccamaw_dwarf'   => ['dwarf', 'waccamaw dwarf'],
    ];

    /** @var list<Species> the species in use */
    public readonly array $species;

    /** @var list<PlantTrait> the traits in use */
    public readonly array $traits;

    /** @var array<string, ColumnTarget> by key, in the order of the dropdown */
    private readonly array $targets;

    public function __construct(PlantMakeupService $makeups, PlantTraitService $traits, FieldValueService $fields)
    {
        $this->species = array_values(array_filter($makeups->allSpecies(), static fn (Species $one): bool => $one->isActive));
        $this->traits = $traits->none()->traits;

        $targets = self::builtIn();
        foreach ($this->species as $one) {
            $short = self::SPECIES_SHORT[(string) $one->key] ?? [];
            $targets[] = new ColumnTarget(self::speciesKey($one), 'Share of ' . $one->name, self::SPECIES, [self::plain($one->name), ...$short]);
        }
        foreach ($this->traits as $trait) {
            $guesses = [self::plain($trait->name), self::plain($trait->shortName()), ...self::TRAIT_SHORT[(string) $trait->key] ?? []];
            $targets[] = new ColumnTarget(self::traitKey($trait), $trait->name, self::TRAITS, $guesses);
        }
        foreach ($fields->formFields(RecordType::Plant) as $field) {
            // Text only: a dropdown or a number needs its own reading, and the note keeps the words meanwhile.
            if (in_array($field->inputType, [InputType::ShortText, InputType::LongText], true)) {
                $targets[] = new ColumnTarget(self::fieldKey($field), $field->label, self::FIELDS, [self::plain($field->label)]);
            }
        }
        $this->targets = array_column($targets, null, 'key');
    }

    public static function speciesKey(Species $species): string
    {
        return 'species:' . $species->id;
    }

    public static function traitKey(PlantTrait $trait): string
    {
        return 'trait:' . $trait->id;
    }

    public static function fieldKey(FieldDefinition $field): string
    {
        return 'field:' . $field->key;
    }

    /** The key a custom field has in the plant form, for a fieldKey(); null for any other target. */
    public static function customFieldOf(string $key): ?string
    {
        return str_starts_with($key, 'field:') ? substr($key, strlen('field:')) : null;
    }

    public function find(string $key): ?ColumnTarget
    {
        return $this->targets[$key] ?? null;
    }

    /** @return array<string, list<ColumnTarget>> group => its targets, for the dropdown */
    public function byGroup(): array
    {
        $groups = [];
        foreach ($this->targets as $target) {
            $groups[$target->group][] = $target;
        }

        return $groups;
    }

    /**
     * The match each heading proposes; a column whose heading says nothing is
     * not in it. A target that takes one column goes to the first that asks for it.
     *
     * @return array<string, string> column => target key
     */
    public function proposedFor(SheetTable $table): array
    {
        $proposed = [];
        foreach ($table->headings as $column => $heading) {
            foreach ($this->targets as $target) {
                $isFree = $target->severalColumns || !in_array($target->key, $proposed, true);
                if ($isFree && in_array(self::plain($heading), $target->guesses, true)) {
                    $proposed[$column] = $target->key;
                    break;
                }
            }
        }

        return $proposed;
    }

    /** A heading for comparing: small letters and digits, single spaces. "Date Received:" is "date received". */
    private static function plain(string $heading): string
    {
        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($heading)));
    }

    /** @return list<ColumnTarget> */
    private static function builtIn(): array
    {
        return [
            new ColumnTarget(self::NAME, 'Plant name', self::PLANT, ['name', 'plant name', 'plant', 'clone', 'clone name', 'cultivar', 'cultivar name', 'label']),
            new ColumnTarget(self::BREEDER_CODE, 'Breeder code', self::PLANT, ['breeder code', 'breeders code', 'breeder s code', 'code']),
            new ColumnTarget(self::POD_PARENT, 'Pod parent (mother)', self::PLANT, ['pod parent', 'pod', 'mother', 'seed parent', 'female parent', 'female']),
            new ColumnTarget(self::POLLEN_PARENT, 'Pollen parent (father)', self::PLANT, ['pollen parent', 'pollen', 'father', 'male parent', 'male']),
            new ColumnTarget(self::HYBRID_CLASS, 'Species or hybrid class', self::PLANT, ['class', 'hybrid class', 'pure simple or complex hybrid', 'species or hybrid']),
            new ColumnTarget(self::GENERATION, 'Generation (F1, F2, BC1…)', self::PLANT, ['generation', 'gen', 'filial', 'filial generation']),
            new ColumnTarget(self::FROM_NAME, 'Received from', self::RECEIVED, ['source', 'from', 'received from', 'vendor', 'seller', 'nursery', 'bought from', 'got from', 'supplier']),
            new ColumnTarget(self::DATE_RECEIVED, 'Date received', self::RECEIVED, ['date received', 'received', 'date', 'date acquired', 'acquired', 'received on', 'date purchased', 'date bought', 'year received']),
            new ColumnTarget(self::RECEIVED_AS, 'Received as', self::RECEIVED, ['received as', 'type', 'form']),
            new ColumnTarget(self::NUMBER_RECEIVED, 'Number received', self::RECEIVED, ['number received', 'number', 'qty', 'quantity', 'count', 'amount', 'how many']),
            new ColumnTarget(self::NOTES, 'Note', self::RECEIVED, ['notes', 'note', 'comments', 'comment', 'remarks', 'description'], severalColumns: true),
        ];
    }
}
