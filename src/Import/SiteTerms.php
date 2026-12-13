<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

use SarrSelectReg\Fields\FieldValueService;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Plants\PlantMakeupService;
use SarrSelectReg\Plants\PlantTraitService;

/**
 * The site's own ids for the names a PlannedPlant uses, and a planned
 * record's makeup, traits and custom fields as the plant form's input, which
 * is what PlantService::createDirect() reads.
 *
 * - a species, by its fixed key in "Sarracenia species", and a variety by its
 *   fixed key in "Sarracenia varieties" (SheetMakeup::SPECIES, VARIETY_SPECIES)
 * - a trait, by its fixed key in "Plant traits" (SheetMakeup::TRAIT_KEYS)
 * - a custom field of plants, by its label: "Wild locale" and "Lineage note"
 *   (LocaleCell), which the owner makes under Admin > Fields
 *
 * Only choices and fields in use count: a retired one is "missing". The
 * lists are read once, the first time they are needed.
 */
final class SiteTerms
{
    /** @var array{species: array<string, int>, varieties: array<string, int>, traits: array<string, int>, fields: array<string, string>}|null */
    private ?array $found = null;

    public function __construct(
        private readonly PlantMakeupService $makeups,
        private readonly PlantTraitService $traits,
        private readonly FieldValueService $fieldValues
    ) {
    }

    /**
     * What the mapping names that the site does not have, one sentence each.
     *
     * @return list<string>
     */
    public function missing(): array
    {
        $found = $this->found();
        $missing = [];
        foreach (SheetMakeup::SPECIES as $key) {
            $speciesKey = SheetMakeup::VARIETY_SPECIES[$key] ?? $key;
            if (!isset($found['species'][$speciesKey])) {
                $missing[] = 'The list "Sarracenia species" has no species in use with the key "' . $speciesKey . '".';
            } elseif ($speciesKey !== $key && !isset($found['varieties'][$key])) {
                $missing[] = 'The list "Sarracenia varieties" has no variety in use with the key "' . $key . '".';
            }
        }
        foreach (SheetMakeup::TRAITS as $label) {
            if (!isset($found['traits'][SheetMakeup::TRAIT_KEYS[$label]])) {
                $missing[] = 'The list "Plant traits" has no trait in use with the key "' . SheetMakeup::TRAIT_KEYS[$label] . '" ("' . $label . '").';
            }
        }
        foreach ([LocaleCell::WILD_LOCALE, LocaleCell::LINEAGE_NOTE] as $label) {
            if (!isset($found['fields'][mb_strtolower($label)])) {
                $missing[] = 'Plants have no custom field "' . $label . '" (make it under Admin > Fields, section Origin).';
            }
        }

        return $missing;
    }

    /**
     * The makeup as the form sends it: one row per share.
     *
     * @return array{class: string, rows: list<array{species: string, variety: string, percent: string}>}
     */
    public function makeupInput(PlannedPlant $planned): array
    {
        $found = $this->found();
        $rows = [];
        foreach ($planned->shares as $key => $percent) {
            $speciesKey = SheetMakeup::VARIETY_SPECIES[$key] ?? $key;
            $rows[] = [
                'species' => (string) $found['species'][$speciesKey],
                'variety' => $speciesKey === $key ? '' : (string) $found['varieties'][$key],
                'percent' => SheetMakeup::number((string) $percent),
            ];
        }

        return ['class' => $planned->hybridClass?->value ?? '', 'rows' => $rows];
    }

    /**
     * The traits as the form sends them.
     *
     * @return array<int, string> trait id => state value
     */
    public function traitsInput(PlannedPlant $planned): array
    {
        $input = [];
        foreach ($planned->traits as $label => $state) {
            $input[$this->found()['traits'][SheetMakeup::TRAIT_KEYS[$label]]] = $state->value;
        }

        return $input;
    }

    /**
     * The two custom fields as the form sends them; a part with no words is left empty.
     *
     * @return array<string, string> field key => text
     */
    public function customInput(PlannedPlant $planned): array
    {
        $fields = $this->found()['fields'];

        return [
            $fields[mb_strtolower(LocaleCell::WILD_LOCALE)]  => $planned->wildLocale ?? '',
            $fields[mb_strtolower(LocaleCell::LINEAGE_NOTE)] => $planned->lineageNote ?? '',
        ];
    }

    /** @return array{species: array<string, int>, varieties: array<string, int>, traits: array<string, int>, fields: array<string, string>} */
    private function found(): array
    {
        if ($this->found !== null) {
            return $this->found;
        }

        $species = [];
        foreach ($this->makeups->allSpecies() as $one) {
            if ($one->isActive && $one->key !== null) {
                $species[$one->key] = $one->id;
            }
        }
        $varieties = [];
        foreach ($this->makeups->allVarieties() as $one) {
            if ($one->isActive && $one->key !== null) {
                $varieties[$one->key] = $one->id;
            }
        }
        $traits = [];
        foreach ($this->traits->none()->traits as $trait) {
            if ($trait->key !== null) {
                $traits[$trait->key] = $trait->id;
            }
        }
        $fields = [];
        foreach ($this->fieldValues->formFields(RecordType::Plant) as $field) {
            $fields[mb_strtolower($field->label)] = $field->key;
        }

        return $this->found = ['species' => $species, 'varieties' => $varieties, 'traits' => $traits, 'fields' => $fields];
    }
}
