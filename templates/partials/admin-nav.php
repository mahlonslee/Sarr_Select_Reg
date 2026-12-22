<?php
/**
 * The small menu at the top of every admin page.
 *
 * Each link lists the address beginnings that count as "in" that area, so
 * /admin/field/12 highlights Fields and /admin/list-items/3 Dropdown lists.
 *
 * @var \SarrSelectReg\Core\View $this
 * @var string                   $currentPath (shared)
 * @var int|null                 $waitingAccounts (shared by Controller::requireAdmin()) new accounts waiting for an Admin's decision
 */
$waiting = (int) ($waitingAccounts ?? 0);
$links = [
    ['path' => '/admin',        'label' => 'Admin home',     'areas' => []],
    ['path' => '/admin/users',  'label' => 'Users',          'areas' => ['/admin/users']],
    ['path' => '/admin/fields', 'label' => 'Fields',         'areas' => ['/admin/fields', '/admin/field/']],
    ['path' => '/admin/lists',  'label' => 'Dropdown lists', 'areas' => ['/admin/lists', '/admin/list-items/', '/admin/classification-names']],
    ['path' => '/admin/variety-matches', 'label' => 'Varieties', 'areas' => ['/admin/variety-matches']],
    ['path' => '/admin/change-log', 'label' => 'Change log', 'areas' => ['/admin/change-log']],
    ['path' => '/admin/backups', 'label' => 'Backups',       'areas' => ['/admin/backups']],
    ['path' => '/admin/settings', 'label' => 'Settings',     'areas' => ['/admin/settings']],
];
?>
<nav class="sub-nav" aria-label="Admin pages">
    <?php foreach ($links as $link): ?>
        <?php
        $isCurrent = $currentPath === $link['path'];
        foreach ($link['areas'] as $area) {
            $isCurrent = $isCurrent || str_starts_with($currentPath, $area);
        }
        ?>
        <a href="<?= $this->e($this->url($link['path'])) ?>" class="sub-nav__link<?= $isCurrent ? ' is-current' : '' ?>"
           <?= $isCurrent ? 'aria-current="page"' : '' ?>><?= $this->e($link['label']) ?><?php if ($link['path'] === '/admin/users' && $waiting > 0): ?>
            <span>(<?= $waiting ?><span class="visually-hidden"> waiting for approval</span>)</span><?php endif; ?></a>
    <?php endforeach; ?>
</nav>
