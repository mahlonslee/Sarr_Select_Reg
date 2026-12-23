<?php

declare(strict_types=1);

namespace SarrSelectReg\Integrity;

use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\PlantName;
use SarrSelectReg\Plants\Stage;

/**
 * The plant-name part of IntegrityCheck (DECISIONS D159, D166, D207): every plant's
 * stored name and name_key are the ones Plants\PlantName gives for its stage.
 *
 * - The name: the plain name (made again from the parts for a made name, the
 *   stored one with its marks taken out for a typed one) with the clone name
 *   marked by stage. A stored name with typed marks, marks at the wrong stage,
 *   the double marks a Registered Cultivar had before D207, or a made name that
 *   no longer matches its parts is listed.
 * - name_key: the key of the plain name (PlantName::key()), as migration
 *   0048 left it and every save writes it.
 * - From Cultivar upward, a plant whose clone name the site cannot place
 *   (none, or not once in a typed name) is listed: it is shown without marks
 *   until its clone name is filled on its Edit page (CultivarNameRule).
 *
 * Works only on rows it is given; it reads nothing itself.
 */
final class PlantNameCheck
{
    /** The columns finding() needs from the plants table. */
    public const COLUMNS = 'id, stage, name, name_key, name_from_parts, species_or_hybrid, variety, clone_name';

    /** @param list<array<string, mixed>> $rows plants rows with COLUMNS */
    public static function finding(array $rows): IntegrityFinding
    {
        $problems = [];
        foreach ($rows as $row) {
            $stage = Stage::tryFrom((string) $row['stage']);
            if ($stage !== null) {
                // A stage the code does not know is reported by the stage check instead.
                array_push($problems, ...self::problems($row, $stage));
            }
        }

        return new IntegrityFinding('Plant names and name keys by stage (Plants\PlantName, D166, D207)', $problems);
    }

    /**
     * @param array<string, mixed> $row
     * @return list<string>
     */
    private static function problems(array $row, Stage $stage): array
    {
        $code = RecordCode::format(Plant::CODE_PREFIX, (int) $row['id']);
        $name = $row['name'] === null ? null : (string) $row['name'];
        $clone = (string) $row['clone_name'];
        $fromParts = (bool) $row['name_from_parts'];
        $plain = $fromParts
            ? PlantName::fromParts((string) $row['species_or_hybrid'], (string) $row['variety'], $clone)
            : PlantName::plain($name);

        $problems = [];
        $expected = PlantName::forStage($plain, $clone, $stage, $fromParts);
        if ($name !== $expected) {
            $problems[] = sprintf('%s (%s): the name is stored as %s; for its stage it should be %s', $code, $stage->label(), self::quoted($name), self::quoted($expected));
        }
        $key = PlantName::key($name);
        if ($row['name_key'] !== $key) {
            $problems[] = sprintf('%s: name_key is %s; it should be %s', $code, self::quoted($row['name_key']), self::quoted($key));
        }
        $marked = $stage->rank() >= PlantName::MARKED_FROM->rank();
        if ($marked && $plain !== null && PlantName::cloneRun($plain, $clone, $fromParts) === null) {
            $problems[] = sprintf(
                '%s (%s) is shown without quotation marks: its clone name is %s; fill "Clone name" with the words of the name that are the clone\'s own',
                $code,
                $stage->label(),
                $clone === '' ? 'empty' : 'not once in its name'
            );
        }

        return $problems;
    }

    private static function quoted(?string $text): string
    {
        return $text === null ? 'empty' : "\u{201C}{$text}\u{201D}";
    }
}
