<?php

declare(strict_types=1);

namespace SarrSelectReg\Pages;

use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;

/**
 * Picks which main-menu items (config/navigation.php) a visitor sees, and
 * adds the number waiting to an item that has a 'count', e.g. "Reviews (3)".
 */
final class Navigation
{
    /**
     * @param list<array{path: string, label: string, show: string, count?: string}> $items
     * @param array<string, callable(): int> $counts how to count each thing an item's 'count' may name;
     *                                               called only for an item this visitor sees
     * @return array<string, string> path => label, for the items this visitor may see
     */
    public static function visibleItems(array $items, ?User $user, array $counts = []): array
    {
        $visible = [];

        foreach ($items as $item) {
            if (!self::canSee($item['show'], $user)) {
                continue;
            }
            $waiting = isset($item['count'], $counts[$item['count']]) ? $counts[$item['count']]() : 0;
            // Nothing waiting: the plain label, so the menu stays quiet.
            $visible[$item['path']] = $item['label'] . ($waiting > 0 ? " ($waiting)" : '');
        }

        return $visible;
    }

    private static function canSee(string $show, ?User $user): bool
    {
        return match ($show) {
            'everyone'  => true,
            'signed_in' => $user !== null,
            'moderator' => $user !== null && $user->role->atLeast(Role::Moderator),
            'admin'     => $user !== null && $user->isAdmin(),
            default     => throw new \InvalidArgumentException("Unknown menu 'show' value '$show' in config/navigation.php."),
        };
    }
}
