<?php

declare(strict_types=1);

/**
 * TEST SITE IN USE: http://localhost:8081 is reading and writing a throw-away copy of the database.
 * The site itself is on the real database.
 * Written by tools/test-env.php, removed by tools/test-env.php off. Do not edit by hand.
 */

return array (
  'app' => 
  array (
    'test_copy' => true,
    'base_url' => '',
  ),
  'database' => 
  array (
    'path' => '/app/storage/database/test-copy.sqlite',
  ),
  'paths' => 
  array (
    'photos' => '/app/storage/database/test-copy-photos',
  ),
  'session' => 
  array (
    'cookie_name' => 'sarrreg_test_session',
  ),
);
