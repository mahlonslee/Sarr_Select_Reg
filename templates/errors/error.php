<?php
/**
 * Friendly error page for visitor-facing errors (404 Not Found, 403 Forbidden, ...).
 * Programming errors are handled by SarrSelectReg\Core\ErrorHandler instead.
 *
 * @var \SarrSelectReg\Core\View $this
 * @var int                      $status
 * @var string                   $message
 * @var array{path: string, label: string}|null $back the record the visitor came from (HttpException::withBackLink()), or null
 */
$headings = [
    400 => 'Something was wrong with that request',
    403 => 'Not allowed',
    404 => 'Page not found',
    405 => 'Not available',
];
?>
<h1><?= $this->e($headings[$status] ?? 'Problem') ?></h1>
<section class="card">
    <p><?= $this->e($message) ?></p>
    <p class="button-row">
        <?php if (($back ?? null) !== null): ?>
            <a class="btn btn--outline" href="<?= $this->e($this->url($back['path'])) ?>">Back to <?= $this->e($back['label']) ?></a>
        <?php endif; ?>
        <a href="<?= $this->e($this->url('/')) ?>">Go to the Home page</a>
    </p>
</section>
