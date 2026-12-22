<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Cultivars\CultivarRepository;

/**
 * The name rule from Cultivar upward (DECISIONS D105, D117, D166): a plant at
 * Cultivar or above
 *
 * - has a name;
 * - has a clone name that its name holds, so the site can put it in
 *   quotation marks (PlantName::forStage()): a made name ends with it, a
 *   typed name holds it exactly once, as whole words (D166);
 * - and no other plant at Cultivar or above has the same name, or the same
 *   clone name whatever the rest of the name: one clone name, one cultivar
 *   (D247), since the ICPS allows no repeat within the pitcher plant family.
 *
 * Names are compared without their quotation marks, like parent names, so
 * marks, capitals and spacing do not matter (PlantName::key()). Below
 * Cultivar names stay free (D20).
 *
 * A cultivar whose plant was removed or moved below Cultivar keeps its record
 * but does not hold the name: another plant can be proposed for it, and the
 * request's page names the earlier plant (Cultivars\CultivarReader). Editing
 * a plant is no such proposal, so an edit cannot take the name of another
 * cultivar's record (changeErrors()).
 *
 * The one place for this rule. It is asked when a request is made and again
 * when it is approved (Stages\StageRequestService), when a plant is placed by
 * hand (PlantStageService), when the ICPS designation is set (IcpsService),
 * and when a plant is renamed or its clone name changed (PlantService).
 * Callers ask inside their transaction.
 */
final class CultivarNameRule
{
    /** The lowest stage the rule applies to. */
    public const FROM = Stage::Cultivar;

    public function __construct(private readonly PlantRepository $plants, private readonly CultivarRepository $cultivars)
    {
    }

    /**
     * Why this plant, with the name it has now, cannot be at this stage, as a
     * sentence for the page; null when it can.
     *
     * @param Stage $stage the stage the plant has or is about to get
     */
    public function problemFor(Plant $plant, Stage $stage): ?string
    {
        return $this->problem($plant, $stage, $plant->name, $plant->cloneName, $plant->nameIsFromParts);
    }

    /**
     * Why this plant cannot be at this stage with this name, as a sentence
     * for the page; null when it can.
     *
     * @param Stage       $stage         the stage the plant has or is about to get
     * @param string|null $name          the name it has or is about to get, marks or none
     * @param string|null $cloneName     the clone name it has or is about to get
     * @param bool        $nameFromParts true when the name is made from the parts
     */
    public function problem(Plant $plant, Stage $stage, ?string $name, ?string $cloneName, bool $nameFromParts): ?string
    {
        $errors = $this->errors($plant, $stage, $name, $cloneName, $nameFromParts);

        return $errors === [] ? null : (string) reset($errors);
    }

    /**
     * The problems with a new name or clone name for the plant at its stage,
     * keyed by the form field to show them at (name or clone_name); empty when
     * there are none. A change only of marks, capitals or spacing, with the
     * same clone name, keeps the same name, so a plant entered before the rule
     * (D117) or before D166 can still be edited.
     *
     * @return array<string, string>
     */
    public function changeErrors(Plant $plant, ?string $name, ?string $cloneName, bool $nameFromParts): array
    {
        $same = PlantName::key($name) === PlantName::key($plant->name)
            && $cloneName === $plant->cloneName
            && $nameFromParts === $plant->nameIsFromParts;

        if ($same) {
            return [];
        }
        $errors = $this->errors($plant, $plant->stage, $name, $cloneName, $nameFromParts);

        return $errors !== [] || $plant->stage->rank() < self::FROM->rank() ? $errors : $this->recordErrors($plant, (string) $cloneName);
    }

    /**
     * The problem with giving this plant, by an edit, a clone name that
     * another cultivar's record has.
     *
     * @return array<string, string>
     */
    private function recordErrors(Plant $plant, string $cloneName): array
    {
        $cultivar = $this->cultivars->named((string) PlantName::key($cloneName));
        if ($cultivar === null || ($plant->isConfirmed() && $plant->cultivarId === $cultivar->id)) {
            return [];
        }

        return ['clone_name' => "There is already a cultivar {$cultivar->quotedName()} ({$cultivar->code()}). If {$plant->code()} is that clone, "
            . 'a Moderator or Admin sets it back below ' . self::FROM->label() . ' first; then change the name and ask for '
            . self::FROM->label() . ' again, so a reviewer can say so.'];
    }

    /**
     * The first problem found, keyed by the form field it belongs to.
     *
     * @return array<string, string>
     */
    private function errors(Plant $plant, Stage $stage, ?string $name, ?string $cloneName, bool $nameFromParts): array
    {
        if ($stage->rank() < self::FROM->rank()) {
            return [];
        }
        $plain = (string) PlantName::plain($name);
        if ($plain === '') {
            return ['name' => "{$plant->code()} has no name. A plant needs a name from " . self::FROM->label() . ' upward.'];
        }
        $cloneProblem = self::cloneProblem($plant, $plain, (string) $cloneName, $nameFromParts);
        if ($cloneProblem !== null) {
            return ['clone_name' => $cloneProblem];
        }
        $taken = $this->fullNameTaken($plant, $plain);
        if ($taken !== null) {
            return ['name' => $taken];
        }
        $taken = $this->cloneNameTaken($plant, (string) $cloneName);

        return $taken === null ? [] : ['clone_name' => $taken];
    }

    /**
     * Why the name this plant has now cannot be that of a plant at Cultivar or
     * above: another plant there has it, or its clone name, already. Null when
     * it is free. Asked alone when a removed record is restored, which changes
     * nothing else.
     */
    public function takenProblem(Plant $plant): ?string
    {
        return $this->fullNameTaken($plant, (string) $plant->name) ?? $this->cloneNameTaken($plant, (string) $plant->cloneName);
    }

    private function cloneNameTaken(Plant $plant, string $cloneName): ?string
    {
        $cultivar = $cloneName === '' ? null : $this->cultivars->named((string) PlantName::key($cloneName));
        $holderId = $cultivar === null ? null : $this->cultivars->confirmedPlantId($cultivar->id);
        $holder = $holderId === null || $holderId === $plant->id ? null : $this->plants->find($holderId);

        return $cultivar === null || $holder === null
            ? null
            : "The clone name \"{$cultivar->name}\" is already that of {$holder->code()}, the plant of the cultivar {$cultivar->code()}. "
                . 'From ' . self::FROM->label() . ' upward each clone name is used once, whatever the rest of the name.';
    }

    private function fullNameTaken(Plant $plant, string $name): ?string
    {
        $plain = (string) PlantName::plain($name);
        foreach ($this->plants->named((string) PlantName::key($plain), $plant->id) as $other) {
            if ($other->stage->rank() >= self::FROM->rank()) {
                return "The name \"{$plain}\" is already that of {$other->code()}, a {$other->stage->label()}. "
                    . 'From ' . self::FROM->label() . ' upward each name is used once.';
            }
        }

        return null;
    }

    /** Why the site could not put the clone name in quotation marks in this name; null when it can. */
    private static function cloneProblem(Plant $plant, string $plain, string $cloneName, bool $nameFromParts): ?string
    {
        $from = self::FROM->label();
        if ($cloneName === '') {
            return "{$plant->code()} has no clone name. From {$from} upward the site puts the clone name in quotation marks: "
                . 'fill "Clone name" on the plant\'s Edit page (the words of the name that are the clone\'s own).';
        }
        if (PlantName::cloneRun($plain, $cloneName, $nameFromParts) !== null) {
            return null;
        }
        $count = PlantName::cloneCount($plain, $cloneName);
        if ($count > 1) {
            return "The clone name \"{$cloneName}\" is in the name of {$plant->code()}, \"{$plain}\", {$count} times, "
                . "so the site cannot tell which to put in quotation marks. From {$from} upward the name holds the clone name once: "
                . 'change the full name or the clone name on the plant\'s Edit page.';
        }

        return "The clone name \"{$cloneName}\" is not in the typed full name of {$plant->code()}, \"{$plain}\". "
            . "From {$from} upward the full name holds the clone name once, as whole words, so the site can put it in quotation marks: "
            . 'change one or the other on the plant\'s Edit page, or empty "Full name" to have the name made from the parts.';
    }
}
