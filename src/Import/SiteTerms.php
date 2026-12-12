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
 * - a species, by its fixed key in "Sarracenia species" (SheetMakeup::SPECIES)
 * - a trait, by its label in "Plant traits", capitals not mattering (SheetMakeup::TRAITS)
 * - a custom field of plants, by its label: "Wild locale" and "Lineage note"
 *   (LocaleCell), which the owner makes under Admin > Fields
 *
 * Only choices and fields in use count: a retired one is "missing". The
 * lists are read once, the first time they are needed.
 */
final class SiteTerms
{
    /** @var array{species: array<string, int>, traits: array<string, int>, fields: array<string, string>}|null */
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
        foreach (array_diff(SheetMakeup::SPECIES, array_keys($found['species'])) as $key) {
            $missing[] = 'The list "Sarracenia species" has no species in use with the key "' . $key . '".';
        }
        foreach (SheetMakeup::TRAITS as $label) {
            if (isset($found['traits'][mb_strtolower($label)])) {
                continue;
            }
            $missing[] = 'The list "Plant traits" has no trait in use named "' . $label . '".';
        }
        foreach ([LocaleCell::WILD_LOCALE, LocaleCell::LINEAGE_NOTE] as $label) {
            if (!isset($found['fields'][mb_strtolower($label)])) {
                $missing[] = 'Plants have no custom field "' . $label . '" (make it under Admin > Fields, section Origin).';
            }
        }

        return $missing;
    }

    /**
     * The makeup as the form sends it.
     *
     * @return array{class: string, share: array<int, string>} share: species id => percent
     */
    public function makeupInput(PlannedPlant $planned): array
    {
        $share = [];
        foreach ($planned->shares as $key => $percent) {
            $share[$this->found()['species'][$key]] = SheetMakeup::number((string) $percent);
        }

        return ['class' => $planned->hybridClass?->value ?? '', 'share' => $share];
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
            $input[$this->found()['traits'][mb_strtolower($label)]] = $state->value;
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

    /** @return array{species: array<string, int>, traits: array<string, int>, fields: array<string, string>} */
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
        // Keyed by the label in small letters; the mapping's labels are looked up the same way.
        $traits = [];
        foreach ($this->traits->none()->traits as $trait) {
            $traits[mb_strtolower($trait->name)] = $trait->id;
        }
        $fields = [];
        foreach ($this->fieldValues->formFields(RecordType::Plant) as $field) {
            $fields[mb_strtolower($field->label)] = $field->key;
        }

        return $this->found = ['species' => $species, 'traits' => $traits, 'fields' => $fields];
    }
}
