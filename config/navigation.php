<?php

declare(strict_types=1);

/**
 * Main menu items, in display order.
 *
 * 'show' says who sees the item:
 *   everyone   all visitors
 *   signed_in  any signed-in user
 *   moderator  Moderators and Admins
 *   admin      Admins only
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
    ['path' => '/my/collection', 'label' => 'My collection', 'show' => 'signed_in'],
    ['path' => '/my/requests',   'label' => 'My requests',   'show' => 'signed_in'],
    ['path' => '/my/suggestions', 'label' => 'My suggestions', 'show' => 'signed_in', 'count' => 'my_suggestions'],
    ['path' => '/reviews', 'label' => 'Reviews', 'show' => 'moderator', 'count' => 'waiting_reviews'],
    ['path' => '/about',   'label' => 'About',   'show' => 'everyone'],
    ['path' => '/admin',   'label' => 'Admin',   'show' => 'admin'],
];
