<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\NameMarks;
use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Crosses\ParentName;

/**
 * The plant form's built-in fields, between what was typed and the columns of
 * the plants table. Nothing here reads or writes the database; every method
 * is static and works only on what it is given.
 *
 * - columns(): the submitted form as table columns, with the problems found.
 * - columnsOf(): the same columns for a plant as it is stored, so
 *   PlantService::update() can tell what changed.
 * - toFormInput(): a stored plant as form values, to fill the edit form.
 *
 * The name is the full name: typed, or put together from its parts by
 * PlantName (D159), with the clone name in quotation marks by the plant's
 * stage (D166). Quotation marks typed in any name, part or parent are taken
 * out (Core\NameMarks): the site adds its own.
 *
 * The generation of a plant entered directly (D230) goes with its parents: a
 * plant from a Growout takes both from its cross.
 *
 * What needs the database stays in PlantService: the custom fields
 * (PlantService::validated(), which calls columns() and then reads them), the
 * name rule from Cultivar upward (guardRename()), and the room left in a
 * Growout (hasRoom()).
 */
final class PlantInput
{
    /**
     * The built-in fields of a submitted form as table columns. Problems are
     * added to $errors under their field names, so the form can show them all
     * at once; the columns are returned either way.
     *
     * @param Growout|null          $growout     the Growout the plant belongs to, if any
     * @param bool                  $fromGrowout true: the parents and the generation come from the cross and are not read
     * @param Stage                 $stage       the plant's stage, which decides the marks in its name
     * @param array<string, mixed>  $input
     * @param array<string, string> $errors
     * @return array<string, mixed>
     */
    public static function columns(?Growout $growout, bool $fromGrowout, Stage $stage, array $input, array &$errors): array
    {
        $columns = self::nameColumns($stage, $input, $errors) + self::pickedColumns($growout, $input, $errors);
        if (!$fromGrowout) {
            $columns += self::parentColumns($input, $errors)
                + RecordedGeneration::columnsFrom($input, empty($input['no_cross']), $errors);
        }

        return $columns;
    }

    /**
     * The form values for an existing plant (the opposite of columns()).
     *
     * @return array<string, mixed>
     */
    public static function toFormInput(Plant $plant): array
    {
        return [
            // A name made from the parts leaves "Full name" empty, so it goes on following the parts.
            // A typed one is shown plain: the marks are the site's, put back on saving.
            'name'              => $plant->nameIsFromParts ? '' : (string) PlantName::plain($plant->name),
            'species_or_hybrid' => (string) $plant->speciesOrHybrid,
            'variety'           => (string) $plant->variety,
            'clone_name'        => (string) $plant->cloneName,
            'breeder_code'      => (string) $plant->breederCode,
            'picked_date'   => $plant->pickedDate?->toFormArray() ?? [],
            'no_cross'      => !$plant->isFromGrowout() && !$plant->hasParents(),
            'pod_parent'    => (string) $plant->typedPodParent,
            'pollen_parent' => (string) $plant->typedPollenParent,
        ] + RecordedGeneration::toFormInput($plant->generation);
    }

    /** @return array<string, mixed> the table columns of an existing plant, as columns() builds them */
    public static function columnsOf(Plant $plant): array
    {
        $columns = [
            'species_or_hybrid'  => $plant->speciesOrHybrid,
            'variety'            => $plant->variety,
            'clone_name'         => $plant->cloneName,
            'breeder_code'       => $plant->breederCode,
            'breeder_code_key'   => $plant->breederCode === null ? null : ParentName::key($plant->breederCode),
            'name'               => $plant->name,
            'name_key'           => PlantName::key($plant->name),
            'name_from_parts'    => (int) $plant->nameIsFromParts,
            'picked_date'        => $plant->pickedDate?->toStored(),
            'picked_date_approx' => (int) ($plant->pickedDate?->approximate ?? false),
        ];
        if ($plant->isFromGrowout()) {
            return $columns;
        }

        $key = static fn (?string $name): ?string => $name === null ? null : ParentName::key($name);

        return $columns + [
            'pod_parent'        => $plant->typedPodParent,
            'pod_parent_key'    => $key($plant->typedPodParent),
            'pollen_parent'     => $plant->typedPollenParent,
            'pollen_parent_key' => $key($plant->typedPollenParent),
        ] + RecordedGeneration::columnsOf($plant->generation);
    }

    /**
     * Did the person type quotation marks anywhere the site takes them out:
     * the full name, a part of it, or a typed parent? The form then says
     * they were left out (D166), so nobody is surprised by the saved name.
     *
     * @param array<string, mixed> $input
     */
    public static function hasMarks(array $input): bool
    {
        foreach (['name', ...array_keys(PlantName::PARTS), 'pod_parent', 'pollen_parent'] as $field) {
            if (NameMarks::has((string) ($input[$field] ?? ''))) {
                return true;
            }
        }

        return false;
    }

    /**
     * The name: its four parts, and the full name they make or that was typed
     * (PlantName), with the clone name marked for the stage (PlantName::forStage()).
     * The full name goes in name, and the key of its plain form in name_key,
     * where they have always been, so nothing that reads a plant's name has
     * to know of the parts or the marks.
     *
     * @param array<string, mixed>  $input
     * @param array<string, string> $errors
     * @return array<string, mixed> the four parts, breeder_code_key, name, name_key, name_from_parts
     */
    private static function nameColumns(Stage $stage, array $input, array &$errors): array
    {
        $parts = [];
        foreach (PlantName::PARTS as $part => $label) {
            $parts[$part] = PlantName::clean((string) ($input[$part] ?? ''));
            if (mb_strlen($parts[$part]) > PlantName::PART_MAX) {
                $errors[$part] = "The \u{201C}{$label}\u{201D} can be at most " . PlantName::PART_MAX . ' characters.';
            }
        }

        $typed = PlantName::clean((string) ($input['name'] ?? ''));
        $plain = PlantName::full($typed, $parts['species_or_hybrid'], $parts['variety'], $parts['clone_name']);
        $isFromParts = $typed === '' && $plain !== null;
        // The plain name is measured: the two marks a stage adds are the site's, not the grower's.
        if (mb_strlen((string) $plain) > PlantService::NAME_MAX) {
            // Never cut short: a name with its end missing would be a different name.
            $errors['name'] = $isFromParts
                ? "The name made from the parts, \u{201C}{$plain}\u{201D}, is longer than " . PlantService::NAME_MAX
                    . ' characters. Shorten a part, or type a shorter full name here.'
                : 'The name can be at most ' . PlantService::NAME_MAX . ' characters.';
        }

        $orNull = static fn (string $text): ?string => $text === '' ? null : $text;

        return array_map($orNull, $parts) + [
            'breeder_code_key' => $parts['breeder_code'] === '' ? null : ParentName::key($parts['breeder_code']),
            'name'             => PlantName::forStage($plain, $parts['clone_name'], $stage, $isFromParts),
            'name_key'         => PlantName::key($plain),
            'name_from_parts'  => (int) $isFromParts,
        ];
    }

    /**
     * @param array<string, mixed>  $input
     * @param array<string, string> $errors
     * @return array<string, mixed> picked_date, picked_date_approx
     */
    private static function pickedColumns(?Growout $growout, array $input, array &$errors): array
    {
        $picked = null;
        try {
            $picked = PartialDate::fromFormArray($input['picked_date'] ?? null);
        } catch (\InvalidArgumentException $error) {
            $errors['picked_date'] = $error->getMessage();
        }
        if ($picked !== null && $growout !== null && $picked->isSurelyBefore($growout->sownDate)) {
            $errors['picked_date'] = 'A plant cannot be picked out before the seed was sown (' . $growout->sownDate->format() . ').';
        }

        return [
            'picked_date'        => $picked?->toStored(),
            'picked_date_approx' => (int) ($picked?->approximate ?? false),
        ];
    }

    /**
     * The parents of a plant entered directly: both names, or neither when the
     * plant is marked as not from a recorded cross (D21).
     *
     * @param array<string, mixed>  $input
     * @param array<string, string> $errors
     * @return array<string, mixed> pod_parent, pod_parent_key, pollen_parent, pollen_parent_key
     */
    private static function parentColumns(array $input, array &$errors): array
    {
        if (!empty($input['no_cross'])) {
            return ['pod_parent' => null, 'pod_parent_key' => null, 'pollen_parent' => null, 'pollen_parent_key' => null];
        }

        $columns = [];
        foreach (['pod_parent' => 'pod parent', 'pollen_parent' => 'pollen parent'] as $field => $label) {
            $name = NameMarks::strip((string) ($input[$field] ?? ''));
            if ($name === '') {
                $errors[$field] = "Type the $label, \"unknown\" if it is not known, or tick \"Not from a recorded cross\".";
            } elseif (mb_strlen($name) > ParentName::MAX_LENGTH) {
                $errors[$field] = "The $label can be at most " . ParentName::MAX_LENGTH . ' characters.';
            }
            $columns[$field] = $name;
            $columns[$field . '_key'] = ParentName::key($name);
        }

        return $columns;
    }
}
