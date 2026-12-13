<?php

declare(strict_types=1);

namespace SarrSelectReg\Pages;

use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;

/**
 * Picks which menu items (config/navigation.php) a visitor sees, says which
 * menu each belongs in, and adds the number waiting to an item that has a
 * 'count', e.g. "Reviews (3)".
 *
 * There are two menus: the main menu under the site's name, and the member's
 * own menu under their name in the header ('menu' => 'account'), which keeps
 * the main menu on one line for a Moderator or Admin (D185).
 */
final class Navigation
{
    /** The main menu under the site's name: the default for an item. */
    public const MAIN = 'main';

    /** The signed-in member's own pages, under their name in the header. */
    public const ACCOUNT = 'account';

    /**
     * @param list<array{path: string, label: string, show: string, menu?: string, count?: string}> $items
     * @param array<string, callable(): int> $counts how to count each thing an item's 'count' may name;
     *                                               called only for an item this visitor sees
     * @return array<string, array{label: string, menu: string, waiting: int}> path => the item, for the
     *         items this visitor may see; the label already ends with the number waiting, if any
     */
    public static function visibleItems(array $items, ?User $user, array $counts = []): array
    {
        $visible = [];

        foreach ($items as $item) {
            if (!self::canSee($item['show'], $user)) {
                continue;
            }
            $waiting = isset($item['count'], $counts[$item['count']]) ? $counts[$item['count']]() : 0;
            $visible[$item['path']] = [
                // Nothing waiting: the plain label, so the menu stays quiet.
                'label'   => $item['label'] . ($waiting > 0 ? " ($waiting)" : ''),
                'menu'    => self::menuOf($item),
                'waiting' => $waiting,
            ];
        }

        return $visible;
    }

    /**
     * The visible items of one menu.
     *
     * @param array<string, array{label: string, menu: string, waiting: int}> $visible from visibleItems()
     * @return array<string, array{label: string, menu: string, waiting: int}>
     */
    public static function itemsOf(array $visible, string $menu): array
    {
        return array_filter($visible, static fn (array $item): bool => $item['menu'] === $menu);
    }

    /**
     * Everything waiting in one menu, added up: the number shown on the
     * member's name, so a count is still seen while their menu is closed.
     *
     * @param array<string, array{label: string, menu: string, waiting: int}> $visible from visibleItems()
     */
    public static function waitingIn(array $visible, string $menu): int
    {
        return array_sum(array_column(self::itemsOf($visible, $menu), 'waiting'));
    }

    /** @param array{menu?: string} $item */
    private static function menuOf(array $item): string
    {
        $menu = $item['menu'] ?? self::MAIN;
        if ($menu !== self::MAIN && $menu !== self::ACCOUNT) {
            throw new \InvalidArgumentException("Unknown menu '$menu' in config/navigation.php.");
        }

        return $menu;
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
