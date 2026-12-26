<?php

declare(strict_types=1);

namespace SarrSelectReg\Cultivars;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\PlantName;
use SarrSelectReg\Plants\PlantRepository;
use SarrSelectReg\Users\User;

/**
 * Keeps a plant and its cultivar in step (D246, D247). The one place that
 * writes plants.cultivar_id and plants.cultivar_link.
 *
 * - A plant at Cultivar or above is the confirmed plant of the cultivar with
 *   its clone name. The record is made when there is none (confirm()).
 * - Moved below Cultivar, it is only labelled as the cultivar (release());
 *   the cultivar's record stays.
 * - The cultivar's name and its confirmed plant's clone name are one name:
 *   changing the plant's changes the cultivar's (rename()).
 *
 * Who may do any of this, and whether the name is free (Plants\CultivarNameRule),
 * is checked by the services that call it: Plants\PlantStageService,
 * PlantService, PlantRemovalService and CultivarLabelService. Every method
 * runs inside the caller's transaction. What follows from the plant's stage is
 * logged on the cultivar, since the plant's history has the stage itself; a
 * label is logged on the plant.
 */
final class CultivarLinkService
{
    private const PLANT = 'plant';
    private const CULTIVAR = 'cultivar';

    /** The change log's field for a plant's cultivar. */
    private const FIELD = 'cultivar';

    public function __construct(
        private readonly PlantRepository $plants,
        private readonly CultivarRepository $cultivars,
        private readonly ChangeLog $changeLog
    ) {
    }

    /** The cultivar with the plant's clone name, made when there is none; null for a plant without a clone name. */
    public function cultivarFor(User $actor, Plant $plant): ?Cultivar
    {
        if ($plant->cloneName === null) {
            return null;
        }
        $key = (string) PlantName::key($plant->cloneName);
        $cultivar = $this->cultivars->named($key);
        if ($cultivar !== null) {
            return $cultivar;
        }

        $id = $this->cultivars->create(['name' => $plant->cloneName, 'name_key' => $key], $actor->id);
        $this->changeLog->record($actor->id, 'create', self::CULTIVAR, $id, 'name', null, $plant->cloneName, 'from ' . $plant->code());

        return $this->cultivars->find($id);
    }

    /** Make the plant the confirmed plant of the cultivar. Nothing happens when it is already. */
    public function confirm(User $actor, Plant $plant, Cultivar $cultivar): void
    {
        if ($plant->isConfirmed() && $plant->cultivarId === $cultivar->id) {
            return;
        }
        $this->write($actor, $plant, $cultivar, CultivarLink::Confirmed);
        if ($plant->cultivarId !== null && $plant->cultivarId !== $cultivar->id) {
            $this->log($actor, $plant, $cultivar, CultivarLink::Confirmed); // it was labelled as another one
        }
        $this->changeLog->record($actor->id, 'edit', self::CULTIVAR, $cultivar->id, 'confirmed_plant', null, $plant->code());
    }

    /** The plant is no longer the cultivar, only labelled as it. Nothing happens to a plant that is not confirmed. */
    public function release(User $actor, Plant $plant): void
    {
        $cultivar = $plant->isConfirmed() ? $this->cultivars->find((int) $plant->cultivarId) : null;
        if ($cultivar === null) {
            return;
        }
        $this->write($actor, $plant, $cultivar, CultivarLink::Labelled);
        $this->changeLog->record($actor->id, 'edit', self::CULTIVAR, $cultivar->id, 'confirmed_plant', $plant->code(), null);
    }

    /** The cultivar the plant is only labelled as, or null. */
    public function labelOf(Plant $plant): ?Cultivar
    {
        return $plant->cultivarId === null || $plant->isConfirmed() ? null : $this->cultivars->find($plant->cultivarId);
    }

    /**
     * Label the plant as a cultivar, or take the label off (null). Not for a
     * confirmed plant, whose cultivar follows its stage.
     *
     * @return bool true when anything changed
     */
    public function label(User $actor, Plant $plant, ?Cultivar $cultivar, ?string $note = null): bool
    {
        if ($plant->isConfirmed() || $plant->cultivarId === $cultivar?->id) {
            return false;
        }
        $this->write($actor, $plant, $cultivar, CultivarLink::Labelled);
        $this->log($actor, $plant, $cultivar, CultivarLink::Labelled, $note);

        return true;
    }

    /** After an edit of the plant: a confirmed plant's cultivar takes its clone name. */
    public function rename(User $actor, Plant $plant): void
    {
        $cultivar = $plant->isConfirmed() ? $this->cultivars->find((int) $plant->cultivarId) : null;
        if ($cultivar === null || $plant->cloneName === null || $plant->cloneName === $cultivar->name) {
            return;
        }
        $this->cultivars->update($cultivar->id, [
            'name'     => $plant->cloneName,
            'name_key' => (string) PlantName::key($plant->cloneName),
        ], $actor->id);
        $this->changeLog->record($actor->id, 'edit', self::CULTIVAR, $cultivar->id, 'name', $cultivar->name, $plant->cloneName, 'with ' . $plant->code());
    }

    private function write(User $actor, Plant $plant, ?Cultivar $cultivar, CultivarLink $link): void
    {
        $this->plants->update($plant->id, [
            'cultivar_id'   => $cultivar?->id,
            'cultivar_link' => $cultivar === null ? null : $link->value,
        ], $actor->id);
    }

    /** Log a change of the plant's cultivar on the plant, in words. */
    private function log(User $actor, Plant $plant, ?Cultivar $cultivar, CultivarLink $link, ?string $note = null): void
    {
        $this->changeLog->record(
            $actor->id,
            'edit',
            self::PLANT,
            $plant->id,
            self::FIELD,
            $plant->cultivarLine(),
            $cultivar === null ? null : self::inWords($link, $cultivar->name, $cultivar->code()),
            $note
        );
    }

    /** "Labelled as 'Bris' (CV-000004)", for the change log and Plant::cultivarLine(). */
    public static function inWords(CultivarLink $link, string $name, string $code): string
    {
        return $link->label() . ' ' . Cultivar::quoted($name) . " ($code)";
    }
}
