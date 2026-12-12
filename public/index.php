<?php

declare(strict_types=1);

/**
 * Front controller: every web request to the site comes through this file.
 *
 * It loads the application (../bootstrap.php) and hands it the request.
 * Nothing else belongs here. See docs/ARCHITECTURE.md for the request flow.
 */

/** @var \SarrSelectReg\Core\App $app */
$app = require dirname(__DIR__) . '/bootstrap.php';

$app->run();
