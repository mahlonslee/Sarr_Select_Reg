<?php
/**
 * Site layout: the frame around every page (header, menu, messages, footer).
 *
 * @var \SarrSelectReg\Core\View  $this
 * @var string                    $pageTitle   title of the current page
 * @var \SarrSelectReg\Core\PageMeta $pageMeta  what the page tells search engines and link previews
 * @var string                    $content     the page's own HTML (already rendered)
 * @var string                    $siteName
 * @var array<string, array{label: string, menu: string, waiting: int}> $navigation the menu items this
 *                                            visitor sees, path => item (Pages\Navigation::visibleItems())
 * @var string                    $currentPath path of the current request
 * @var \SarrSelectReg\Users\User|null $currentUser the signed-in user, or null
 * @var \SarrSelectReg\Core\Flash $flash       one-time messages
 * @var bool                      $testCopyInUse true while tools/test-env.php has the site on the test copy
 */

use SarrSelectReg\Pages\Navigation;

?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $this->e($pageTitle) ?> – <?= $this->e($siteName) ?></title>
    <?= $this->partial('layout/meta', ['pageTitle' => $pageTitle, 'pageMeta' => $pageMeta]) ?>
    <link rel="stylesheet" href="<?= $this->e($this->asset('css/site.css')) ?>">
    <!-- Loaded in <head> so the saved light/dark choice applies before the page paints. -->
    <script src="<?= $this->e($this->asset('js/theme.js')) ?>"></script>
    <script src="<?= $this->e($this->asset('js/menu.js')) ?>" defer></script>
    <script src="<?= $this->e($this->asset('js/dependent-select.js')) ?>" defer></script>
    <script src="<?= $this->e($this->asset('js/table-scroll.js')) ?>" defer></script>
    <!-- Suggestions under any search box with data-suggest; it asks the address given here (D171). -->
    <script src="<?= $this->e($this->asset('js/search-suggest.js')) ?>" defer
            data-suggest-url="<?= $this->e($this->url('/search/suggest')) ?>"></script>
</head>
<body>
<!-- The first thing the Tab key reaches: past the header and menu, straight to the page. -->
<a class="skip-link" href="#main">Skip to content</a>
<header class="site-header">
    <?php /* On a phone the header is one row, the site's name and "Menu"; the button opens a panel with
             the tools (theme, the member's menu, Sign out) and the main menu under it (D190). A
             wider screen shows everything and hides the button (site.css, sections 3 and 5). */ ?>
    <div class="site-header__inner">
        <a class="site-header__brand" href="<?= $this->e($this->url('/')) ?>"><?= $this->e($siteName) ?></a>
        <button type="button" class="btn btn--header site-header__menu-button"
                data-menu-toggle aria-controls="header-tools main-nav" aria-expanded="false">Menu</button>
        <div id="header-tools" class="site-header__tools">
            <button type="button" class="btn btn--header" data-theme-toggle>Light</button>
            <?php if ($currentUser !== null): ?>
                <?= $this->partial('layout/account-menu', [
                    'items'   => Navigation::itemsOf($navigation, Navigation::ACCOUNT),
                    'waiting' => Navigation::waitingIn($navigation, Navigation::ACCOUNT),
                ]) ?>
                <form method="post" action="<?= $this->e($this->url('/sign-out')) ?>" class="inline-form">
                    <?= $this->csrfField() ?>
                    <button type="submit" class="btn btn--header">Sign out</button>
                </form>
            <?php else: ?>
                <a class="btn btn--header" href="<?= $this->e($this->url('/sign-in')) ?>">Sign in</a>
            <?php endif; ?>
        </div>
    </div>
    <nav id="main-nav" class="main-nav" aria-label="Main menu">
        <?php foreach (Navigation::itemsOf($navigation, Navigation::MAIN) as $path => $item): ?>
            <?php $isCurrent = $path === '/' ? $currentPath === '/' : str_starts_with($currentPath, $path); ?>
            <a href="<?= $this->e($this->url($path)) ?>"
               class="main-nav__link<?= $isCurrent ? ' is-current' : '' ?>"
               <?= $isCurrent ? 'aria-current="page"' : '' ?>><?= $this->e($item['label']) ?></a>
        <?php endforeach; ?>
    </nav>
</header>

<!-- tabindex="-1" lets the skip link move the keyboard focus here, not only the view. -->
<main id="main" class="page" tabindex="-1">
    <?php if ($testCopyInUse ?? false): ?>
        <div class="flash flash--warning" role="note">
            Test copy of the database in use. Changes made now are thrown away when testing ends.
        </div>
    <?php endif; ?>
    <?php foreach ($flash->takeAll() as $message): ?>
        <?php /* A screen reader is told of an error at once (alert); other messages wait their turn (status). */ ?>
        <div class="flash flash--<?= $this->e($message['type']) ?>"
             role="<?= $message['type'] === \SarrSelectReg\Core\Flash::ERROR ? 'alert' : 'status' ?>"><?= $this->e($message['message']) ?></div>
    <?php endforeach; ?>

    <?= $content /* already escaped by the page template */ ?>
</main>

<footer class="site-footer">
    <p>
        <?= $this->e($siteName) ?> · a community record of <em>Sarracenia</em> in cultivation ·
        <a href="<?= $this->e($this->url('/about')) ?>">About</a> ·
        <a href="<?= $this->e($this->url('/privacy')) ?>">Privacy</a>
    </p>
</footer>
</body>
</html>
