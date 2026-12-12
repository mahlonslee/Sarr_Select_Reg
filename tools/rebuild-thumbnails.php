<?php

declare(strict_types=1);

/**
 * Make the thumbnail of every stored photo anew from its display copy.
 *
 * Needed only after a change to how thumbnails are made (their size, their
 * shape, the watermark on them). Each keeps the square its uploader framed it
 * to, or the centre square. The display copies and the database are not
 * changed.
 *
 * Usage (from the project folder):
 *   C:\xampp\php\php.exe tools\rebuild-thumbnails.php
 */

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

/** @var \SarrSelectReg\Core\App $app */
$app = require dirname(__DIR__) . '/bootstrap.php';

$result = $app->photoService()->rebuildThumbnails();

echo 'Thumbnails made: ' . $result['made'] . PHP_EOL;
if ($result['missing'] !== []) {
    echo 'No picture file on disk for photo ' . implode(', ', $result['missing']) . ' (left as it was).' . PHP_EOL;
}
