<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\LogFile;
use SarrSelectReg\Tests\TestCase;

/**
 * The size cap for storage/logs/php-errors.log (Core\LogFile). Everything
 * happens in a temporary folder; the site's own log is never touched.
 */
final class LogFileTest extends TestCase
{
    private string $folder;
    private string $log;

    public function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/sarr-log-' . bin2hex(random_bytes(4));
        mkdir($this->folder, 0775, true);
        $this->log = $this->folder . '/php-errors.log';
    }

    public function tearDown(): void
    {
        foreach (glob($this->folder . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->folder);
    }

    public function testAFileUnderOrAtTheCapIsLeftAlone(): void
    {
        file_put_contents($this->log, str_repeat('x', 100));

        $this->assertFalse(LogFile::capSize($this->log, 100));
        $this->assertSame(100, filesize($this->log));
        $this->assertFalse(is_file($this->log . LogFile::OLD_SUFFIX));
    }

    public function testAFileOverTheCapIsSetAsideAndANewOneStarts(): void
    {
        file_put_contents($this->log, str_repeat('x', 101));

        $this->assertTrue(LogFile::capSize($this->log, 100));
        $this->assertFalse(is_file($this->log), 'The next entry starts a new file.');
        $this->assertSame(101, filesize($this->log . LogFile::OLD_SUFFIX));
    }

    public function testOnlyOneOlderFileIsKept(): void
    {
        file_put_contents($this->log . LogFile::OLD_SUFFIX, 'the file before');
        file_put_contents($this->log, str_repeat('y', 200));

        $this->assertTrue(LogFile::capSize($this->log, 100));
        $this->assertSame(str_repeat('y', 200), file_get_contents($this->log . LogFile::OLD_SUFFIX));
        $this->assertSame(1, count(glob($this->folder . '/*') ?: []), 'Nothing else is left in the folder.');
    }

    public function testNoFileAndNoCapAreBothFine(): void
    {
        $this->assertFalse(LogFile::capSize($this->log, 100), 'No log yet.');

        file_put_contents($this->log, str_repeat('x', 500));
        $this->assertFalse(LogFile::capSize($this->log, 0), 'A cap of 0 means no cap.');
        $this->assertSame(500, filesize($this->log));
    }

    public function testTheSiteHasACapSet(): void
    {
        // The default in config/config.php: a real number of bytes, not "no cap".
        $defaults = require dirname(__DIR__, 2) . '/config/config.php';

        $this->assertTrue(is_int($defaults['logs']['max_bytes']) && $defaults['logs']['max_bytes'] > 0);
    }
}
