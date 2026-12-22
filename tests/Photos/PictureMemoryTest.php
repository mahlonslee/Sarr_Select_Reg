<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Photos;

use SarrSelectReg\Photos\PhotoUploadService;
use SarrSelectReg\Photos\PictureMemory;
use SarrSelectReg\Tests\TestCase;

/**
 * Which pictures fit in PHP's memory_limit (Photos\PictureMemory).
 */
final class PictureMemoryTest extends TestCase
{
    private const MB = 1024 * 1024;

    public function testAnOrdinaryPhonePhotoFitsInTheUsualLimitAndTheLargestDoesNot(): void
    {
        $this->assertTrue(PictureMemory::fits(12_000_000, IMAGETYPE_JPEG, 128 * self::MB, 4 * self::MB));
        $this->assertFalse(PictureMemory::fits(50_000_000, IMAGETYPE_JPEG, 128 * self::MB, 4 * self::MB));
    }

    public function testTheLargestPictureOfEveryKindFitsInTheLimitTheSiteAsksFor(): void
    {
        foreach ([IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP] as $type) {
            $this->assertTrue(PictureMemory::fits(50_000_000, $type, 512 * self::MB, 24 * self::MB));
        }
    }

    public function testAPngNeedsMoreThanAJpegAndNoLimitFitsEverything(): void
    {
        $this->assertTrue(PictureMemory::fits(20_000_000, IMAGETYPE_JPEG, 128 * self::MB, 0));
        $this->assertFalse(PictureMemory::fits(20_000_000, IMAGETYPE_PNG, 128 * self::MB, 0));
        $this->assertTrue(PictureMemory::fits(50_000_000, IMAGETYPE_PNG, -1, 0));
    }

    public function testBothServerSettingsFilesAskForTheSameLimit(): void
    {
        $public = dirname(__DIR__, 2) . '/public';
        $this->assertSame(1, preg_match('/^memory_limit = 512M$/m', (string) file_get_contents($public . '/.user.ini')));
        // One file more than the site takes, or PHP would drop the eleventh photo without a word.
        $files = PhotoUploadService::MAX_FILES + 1;
        $this->assertSame(1, preg_match("/^max_file_uploads = $files$/m", (string) file_get_contents($public . '/.user.ini')));
        $this->assertSame(2, substr_count((string) file_get_contents($public . '/.htaccess'), "php_value max_file_uploads $files\n"));
        // Once for each name PHP's Apache module can have.
        $this->assertSame(2, preg_match_all('/^\s+php_value memory_limit 512M$/m', (string) file_get_contents($public . '/.htaccess')));
    }
}
