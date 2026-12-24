<?php

declare(strict_types=1);

namespace SarrSelectReg\Fields;

/**
 * Moves one entry up or down in an ordered list of ids. Shared by the
 * "move up / move down" buttons for fields and for dropdown choices.
 */
final class Reorder
{
    public const UP = 'up';
    public const DOWN = 'down';

    /**
     * Return $ids with $id swapped with its neighbour. Unchanged when $id is
     * already at that end, or not in the list.
     *
     * @param list<int> $ids
     * @return list<int>
     */
    public static function move(array $ids, int $id, string $direction): array
    {
        if ($direction !== self::UP && $direction !== self::DOWN) {
            throw new \InvalidArgumentException("Direction must be 'up' or 'down'.");
        }

        $position = array_search($id, $ids, true);
        if ($position === false) {
            return $ids;
        }

        $neighbour = $direction === self::UP ? $position - 1 : $position + 1;
        if ($neighbour < 0 || $neighbour >= count($ids)) {
            return $ids;
        }

        [$ids[$position], $ids[$neighbour]] = [$ids[$neighbour], $ids[$position]];

        return array_values($ids);
    }
}
