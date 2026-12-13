<?php

declare(strict_types=1);

/**
 * Menu items, in display order.
 *
 * 'show' says who sees the item:
 *   everyone   all visitors
 *   signed_in  any signed-in user
 *   moderator  Moderators and Admins
 *   admin      Admins only
 *
 * 'menu' (optional) says which menu the item is in:
 *   main     the main menu under the site's name (the default)
 *   account  the member's own menu, under their name in the header; it is
 *            for 'signed_in' items, and "My account" always heads it
 *
 * 'count' (optional) names something to count and show after the label when
 * it is not zero, e.g. "Reviews (3)". What each name counts is set where the
 * menu is built, in Core\App::view().
 *
 * Items are added here as each part of the site is built (see the build
 * phases in docs/REBUILD_PLAN.md). Hiding a menu item is only a convenience:
 * every page also checks permissions itself.
 */

return [
    ['path' => '/',        'label' => 'Home',    'show' => 'everyone'],
    ['path' => '/crosses', 'label' => 'Crosses', 'show' => 'everyone'],
    ['path' => '/plants',  'label' => 'Plants',  'show' => 'everyone'],
    ['path' => '/growers', 'label' => 'Growers', 'show' => 'everyone'],
    ['path' => '/my/collection',  'label' => 'My collection',  'show' => 'signed_in', 'menu' => 'account'],
    ['path' => '/my/requests',    'label' => 'My requests',    'show' => 'signed_in', 'menu' => 'account'],
    ['path' => '/my/suggestions', 'label' => 'My suggestions', 'show' => 'signed_in', 'menu' => 'account', 'count' => 'my_suggestions'],
    ['path' => '/reviews', 'label' => 'Reviews', 'show' => 'moderator', 'count' => 'waiting_reviews'],
    ['path' => '/about',   'label' => 'About',   'show' => 'everyone'],
    ['path' => '/admin',   'label' => 'Admin',   'show' => 'admin'],
];
