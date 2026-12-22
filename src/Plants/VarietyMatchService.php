<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Audit\ModeratorReason;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Users\User;

/**
 * Admin > Varieties from names (D195, batch K3): the varieties proposed for
 * the species shares recorded without one, read from each plant's name, and
 * the Admin's decision on each.
 *
 * - A proposal is made for a share of a species that has varieties (Alata,
 *   Flava, Minor, Purpurea, Rubra as the list stands), of a plant that is not
 *   removed, when its name names exactly one variety for the whole share
 *   (VarietyMatcher, VarietyMatchRow). The name read is plants.name, and the "Variety" part of
 *   the name when the full name does not already hold it.
 * - **Nothing is set without the Admin's tick.** A ticked proposal is checked
 *   again when it is sent: one that no longer stands (the share was changed
 *   meanwhile, or the proposal was struck) is left, and counted.
 * - Setting it goes through PlantMakeupService::save(), the one place that
 *   changes a makeup, so it is in the plant's history like any other change
 *   of its shares; on a plant someone else added, the reason REASON is logged
 *   with it (ModeratorReason, D57).
 * - A struck proposal is kept (variety_match_strikes) and not made again
 *   until an Admin asks for it again. Striking changes no record.
 * - Only Admins, checked here as well as by the controller.
 */
final class VarietyMatchService
{
    /** The Admin's choices for one proposal, as the form sends them. */
    public const SET = 'set';
    public const STRIKE = 'strike';

    /** The reason logged when the plant is someone else's. */
    public const REASON = "Variety read from the plant's name and ticked on Admin > Varieties from names.";

    public function __construct(
        private readonly Database $db,
        private readonly VarietyMatchRepository $matches,
        private readonly PlantMakeupService $makeups,
        private readonly PlantRepository $plants,
        private readonly ClassificationNameService $classificationNames,
        private readonly ChangeLog $changeLog
    ) {
    }

    /**
     * What the page shows: the proposals, strongest first and then by plant,
     * leaving out struck ones; and the unclear rows, by plant.
     *
     * @return array{proposals: list<VarietyMatchRow>, unclear: list<VarietyMatchRow>}
     */
    public function rows(): array
    {
        $struck = $this->matches->struckKeys();
        $proposals = [];
        $unclear = [];
        foreach ($this->rowsOf(null) as $row) {
            if (!$row->isProposal()) {
                $unclear[] = $row;
            } elseif (!isset($struck[$row->key()])) {
                $proposals[] = $row;
            }
        }
        usort($proposals, static fn (VarietyMatchRow $a, VarietyMatchRow $b): int => [$a->match()->strength->value, $a->plantId]
            <=> [$b->match()->strength->value, $b->plantId]);

        return ['proposals' => $proposals, 'unclear' => $unclear];
    }

    /**
     * Every struck proposal, newest first, with its species and variety.
     *
     * @return list<array{key: string, plant_id: int, plant_code: string, plant_name: string, share: string, struck_by_name: string, struck_at: string}>
     */
    public function struck(): array
    {
        $species = [];
        foreach ($this->makeups->allSpecies() as $one) {
            $species[$one->id] = $one;
        }
        $varieties = [];
        foreach ($this->makeups->allVarieties() as $one) {
            $varieties[$one->id] = $one;
        }

        $struck = [];
        foreach ($this->matches->strikes() as $row) {
            $speciesName = isset($species[$row['species_item_id']]) ? $species[$row['species_item_id']]->name : '?';
            $variety = $varieties[$row['variety_item_id']] ?? null;
            $struck[] = [
                'key'            => VarietyMatchRow::keyOf($row['plant_id'], $row['species_item_id'], $row['variety_item_id']),
                'plant_id'       => $row['plant_id'],
                'plant_code'     => RecordCode::format(Plant::CODE_PREFIX, $row['plant_id']),
                'plant_name'     => $row['plant_name'],
                'share'          => $speciesName . ' ' . ($variety === null ? '?' : $variety->inName()),
                'struck_by_name' => $row['struck_by_name'],
                'struck_at'      => $row['struck_at'],
            ];
        }

        return $struck;
    }

    /**
     * Carry out the Admin's choices: set each ticked variety, strike each
     * struck proposal, in one transaction. A key whose choice is neither SET
     * nor STRIKE is left as it is.
     *
     * @param array<mixed, mixed> $choices VarietyMatchRow::key() => SET, STRIKE or anything else
     * @return array{set: int, struck: int, gone: int} how many were set and struck, and how many no longer stood
     */
    public function decide(User $admin, array $choices): array
    {
        self::guardAdmin($admin);

        return $this->db->transaction(function () use ($admin, $choices): array {
            $done = ['set' => 0, 'struck' => 0, 'gone' => 0];
            $struck = $this->matches->struckKeys();
            $reasonLogged = [];
            foreach ($choices as $key => $choice) {
                if ($choice !== self::SET && $choice !== self::STRIKE) {
                    continue;
                }
                $row = $this->standingProposal((string) $key);
                if ($row === null || isset($struck[$row->key()])) {
                    $done['gone']++;
                    continue;
                }
                if ($choice === self::STRIKE) {
                    $this->matches->strike($row->plantId, $row->share->species->id, $row->match()->variety->id, $admin->id);
                    $done['struck']++;
                    continue;
                }
                $this->makeups->save($admin, $row->plantId, $row->makeupWithVariety());
                // The makeup is in tables of its own; this sets the plant's "last changed".
                $this->plants->update($row->plantId, [], $admin->id);
                if (!isset($reasonLogged[$row->plantId])) {
                    $reason = ModeratorReason::isNeeded($admin, $row->ownerId) ? self::REASON : null;
                    ModeratorReason::log($this->changeLog, $admin, 'plant', $row->plantId, $reason);
                    $reasonLogged[$row->plantId] = true;
                }
                $done['set']++;
            }

            return $done;
        });
    }

    /**
     * Let a struck proposal be made again.
     *
     * @return bool false when there was no such strike
     */
    public function unstrike(User $admin, string $key): bool
    {
        self::guardAdmin($admin);
        $ids = self::idsOf($key);

        return $ids !== null && $this->matches->unstrike(...$ids);
    }

    /**
     * The proposal a key names, read afresh from the database (so a plant
     * whose other share was set a moment ago is read as it is now), or null
     * when it no longer stands.
     */
    private function standingProposal(string $key): ?VarietyMatchRow
    {
        $ids = self::idsOf($key);
        if ($ids === null) {
            return null;
        }
        foreach ($this->rowsOf($ids[0]) as $row) {
            if ($row->isProposal() && $row->key() === $key) {
                return $row;
            }
        }

        return null;
    }

    /**
     * The rows of every plant with an open share, or of one plant.
     *
     * @return list<VarietyMatchRow>
     */
    private function rowsOf(?int $plantId): array
    {
        $plants = $this->matches->plantsWithOpenShares($plantId);
        if ($plants === []) {
            return [];
        }
        $makeups = $this->makeups->ofPlants(array_column($plants, 'id'));
        $matcher = new VarietyMatcher($this->makeups->allVarieties(), $this->makeups->allSpecies(), $this->classificationNames->all()->varietyWords());

        $rows = [];
        foreach ($plants as $plant) {
            $makeup = $makeups[$plant['id']];
            $name = self::nameToRead($plant['name'], $plant['variety']);
            foreach ($makeup->shares as $share) {
                $found = $matcher->matchesFor($name, $share, $makeup);
                if ($found !== []) {
                    $rows[] = new VarietyMatchRow($plant['id'], $plant['name'], $plant['created_by'], $share, $found, $makeup);
                }
            }
        }

        return $rows;
    }

    /**
     * The full name, with the "Variety" part of the name after it when the
     * name does not hold it already. That part speaks for the whole plant, so
     * a name that writes a cross goes in brackets first (CrossedName).
     */
    private static function nameToRead(string $name, ?string $varietyPart): string
    {
        $varietyPart = trim((string) $varietyPart);
        if ($varietyPart === '' || str_contains(mb_strtolower($name), mb_strtolower($varietyPart))) {
            return $name;
        }

        return (CrossedName::of($name)->hasCross() ? '(' . $name . ')' : $name) . ' ' . $varietyPart;
    }

    /**
     * A key's plant, species and variety ids, or null when it is not a key.
     *
     * @return array{0: int, 1: int, 2: int}|null
     */
    private static function idsOf(string $key): ?array
    {
        if (preg_match('/^(\d{1,18}):(\d{1,18}):(\d{1,18})$/', $key, $parts) !== 1) {
            return null;
        }

        return [(int) $parts[1], (int) $parts[2], (int) $parts[3]];
    }

    private static function guardAdmin(User $actor): void
    {
        if (!$actor->isAdmin()) {
            throw HttpException::forbidden('Only Admins can set varieties from plant names.');
        }
    }
}
