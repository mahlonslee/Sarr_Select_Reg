<?php
/**
 * The signed-in member's own menu, opened from their name in the header (D185): My account,
 * then the 'account' items of config/navigation.php (My collection, My requests, My suggestions).
 *
 * A <details> list, so it opens and closes without JavaScript; menu.js only closes it on a
 * click elsewhere or the Escape key. The number waiting in it is also on the name, so it
 * is seen while the menu is closed.
 *
 * @var \SarrSelectReg\Core\View $this
 * @var \SarrSelectReg\Users\User $currentUser (shared)
 * @var string $currentPath (shared)
 * @var array<string, array{label: string, menu: string, waiting: int}> $items the member's own items, path => item
 * @var int $waiting everything waiting in those items, added up
 */
$links = ['/account' => 'My account'] + array_map(static fn (array $item): string => $item['label'], $items);
?>
<details class="account-menu" data-account-menu>
    <summary class="btn btn--header account-menu__name"><?= $this->e($currentUser->displayName) ?><?php if ($waiting > 0): ?>
        (<?= $waiting ?><span class="visually-hidden"> waiting</span>)<?php endif; ?></summary>
    <ul class="account-menu__list">
        <?php foreach ($links as $path => $label): ?>
            <?php $isCurrent = str_starts_with($currentPath, $path); ?>
            <li><a href="<?= $this->e($this->url($path)) ?>"
                   class="account-menu__link<?= $isCurrent ? ' is-current' : '' ?>"
                   <?= $isCurrent ? 'aria-current="page"' : '' ?>><?= $this->e($label) ?></a></li>
        <?php endforeach; ?>
    </ul>
</details>
