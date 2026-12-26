<?php

declare(strict_types=1);

namespace SarrSelectReg\Cultivars;

use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Users\User;

/**
 * Rules for "Labelled as cultivar" on the plant form (D248): the plant was
 * received under that cultivar's name. It does not say that it is that plant.
 *
 * - Whoever may edit the plant sets it, changes it and takes it off, at any
 *   stage below Cultivar. Any number of plants may have the same label.
 * - It names a cultivar that is on record, by its name, its ICPS name or its
 *   CV- ID. A label never makes a cultivar: an Admin adds one
 *   (CultivarService), or a plant reaches Cultivar.
 * - A seedling never takes its parent's cultivar name, so a plant picked out
 *   of a Growout is not given a label. One it has already (it was a Cultivar
 *   once, or a labelled record was merged into it) can stay or be taken off.
 * - The plant of a cultivar has no label: it is the cultivar.
 *
 * Plants\PlantService calls read() with its other checks and save() inside
 * its transaction.
 */
final class CultivarLabelService
{
    /** The form's field. */
    public const FIELD = 'cultivar_label';

    public function __construct(
        private readonly CultivarReader $reader,
        private readonly CultivarLinkService $links
    ) {
    }

    /** Is the field on the form? Not when a plant is or was picked out of a Growout, unless it has a label. */
    public static function isOffered(?Plant $plant, bool $fromGrowout): bool
    {
        return $plant?->isConfirmed() !== true && (!$fromGrowout || $plant?->cultivarId !== null);
    }

    /**
     * The cultivar the plant will be labelled as after its form is saved, or
     * null for none.
     *
     * @param mixed      $typed the field as submitted; null when the form did not have it, which leaves the label as it is
     * @param Plant|null $plant the plant as it is before the edit; null for a new one
     * @throws ValidationException
     */
    public function read(mixed $typed, ?Plant $plant, bool $fromGrowout): ?Cultivar
    {
        $current = $plant === null ? null : $this->links->labelOf($plant);
        if (!is_string($typed) || !self::isOffered($plant, $fromGrowout)) {
            return $current;
        }
        $typed = trim($typed);
        if ($typed === '') {
            return null;
        }
        $cultivar = $this->reader->called($typed);
        if ($cultivar === null) {
            throw new ValidationException([self::FIELD => RecordCode::parse(Cultivar::CODE_PREFIX, $typed) !== null
                ? "There is no cultivar with the ID $typed."
                : "\u{201C}{$typed}\u{201D} is not on the Cultivars page. Choose a name that is, or leave this empty; an Admin can add a cultivar."]);
        }
        if ($fromGrowout && $cultivar->id !== $current?->id) {
            throw new ValidationException([self::FIELD => 'A plant from a Growout is a seedling, and a seedling does not take a cultivar\'s name. '
                . 'Keep the label it has, or empty the box.']);
        }

        return $cultivar;
    }

    /** Give the plant the label read(). Call it inside the transaction of the edit. @return bool true when it changed */
    public function save(User $actor, Plant $plant, ?Cultivar $cultivar): bool
    {
        return $this->links->label($actor, $plant, $cultivar);
    }

    /** The field's value for a plant: the name of the cultivar it is labelled as. */
    public static function toFormInput(Plant $plant): string
    {
        return $plant->isConfirmed() ? '' : (string) $plant->cultivarName;
    }
}
