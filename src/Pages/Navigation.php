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
     * @param list<array{path: string, label: string, show: string, menu?: string, count?: string|array<string, string>, also?: list<string>}> $items
     * @param array<string, callable(): int> $counts how to count each thing an item's 'count' may name;
     *                                               called only for an item this visitor sees
     * @return array<string, array{label: string, menu: string, waiting: int, areas: list<string>}> path => the item,
     *         for the items this visitor may see; the label already ends with the number waiting, if any
     */
    public static function visibleItems(array $items, ?User $user, array $counts = []): array
    {
        $visible = [];

        foreach ($items as $item) {
            if (!self::canSee($item['show'], $user)) {
                continue;
            }
            $shown = self::countsOf($item, $counts);
            $visible[$item['path']] = [
                // Nothing waiting: the plain label, so the menu stays quiet.
                'label'   => $item['label'] . ($shown === [] ? '' : ' (' . implode(', ', array_keys($shown)) . ')'),
                'menu'    => self::menuOf($item),
                'waiting' => array_sum($shown),
                // The addresses of the pages it stands for, for isCurrent().
                'areas'   => [$item['path'], ...($item['also'] ?? [])],
            ];
        }

        return $visible;
    }

    /**
     * Is the page at $currentPath one of the item's? The pages in and below
     * each of its areas are; Home is only itself.
     *
     * @param array{areas: list<string>} $item from visibleItems()
     */
    public static function isCurrent(array $item, string $currentPath): bool
    {
        foreach ($item['areas'] as $area) {
            if ($currentPath === $area || ($area !== '/' && str_starts_with($currentPath, $area . '/'))) {
                return true;
            }
        }

        return false;
    }

    /**
     * The counts of one item that are not zero, each as its text after the label
     * ("3", or "1 to decide" when the count has words) => the number.
     *
     * An item's 'count' is one name ("Reviews (3)"), or a list of names with
     * the words that say what each number is ("Suggestions (1 to decide,
     * 2 decided)"), for an item whose page holds more than one kind of thing
     * waiting (D190).
     *
     * @param array{count?: string|array<string, string>} $item
     * @param array<string, callable(): int> $counts
     * @return array<string, int>
     */
    private static function countsOf(array $item, array $counts): array
    {
        $named = $item['count'] ?? [];
        $named = is_string($named) ? [$named => ''] : $named;
        $shown = [];
        foreach ($named as $name => $words) {
            $number = isset($counts[$name]) ? $counts[$name]() : 0;
            if ($number > 0) {
                $shown[trim($number . ' ' . $words)] = $number;
            }
        }

        return $shown;
    }

    /**
     * The visible items of one menu.
     *
     * @param array<string, array{label: string, menu: string, waiting: int, areas: list<string>}> $visible from visibleItems()
     * @return array<string, array{label: string, menu: string, waiting: int, areas: list<string>}>
     */
    public static function itemsOf(array $visible, string $menu): array
    {
        return array_filter($visible, static fn (array $item): bool => $item['menu'] === $menu);
    }

    /**
     * Everything waiting in one menu, added up: the number shown on the
     * member's name, so a count is still seen while their menu is closed.
     *
     * @param array<string, array{label: string, menu: string, waiting: int, areas: list<string>}> $visible from visibleItems()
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
