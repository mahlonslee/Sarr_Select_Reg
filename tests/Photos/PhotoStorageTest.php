<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Photos;

use SarrSelectReg\Photos\PhotoStorage;
use SarrSelectReg\Tests\TestCase;

/**
 * Writing the photo files: both of a photo's files or neither, and a new
 * thumbnail only once it is whole. A folder in the file's place stands in for
 * a full disk: either way PHP cannot write the file.
 */
final class PhotoStorageTest extends TestCase
{
    private string $folder;
    private PhotoStorage $storage;

    public function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/sarr-photos-' . bin2hex(random_bytes(4));
        mkdir($this->folder);
        $this->storage = new PhotoStorage($this->folder);
    }

    public function tearDown(): void
    {
        foreach (array_diff(scandir($this->folder), ['.', '..']) as $entry) {
            $path = $this->folder . '/' . $entry;
            is_dir($path) ? rmdir($path) : unlink($path);
        }
        rmdir($this->folder);
    }

    public function testAPhotoWhoseThumbnailCannotBeWrittenLeavesNoFile(): void
    {
        $name = $this->storage->newName();
        mkdir($this->folder . '/' . $name . '_thumb.jpg');

        $this->assertThrows(\RuntimeException::class, fn () => $this->storage->store($name, 'display', 'thumb'));

        $this->assertFalse(is_file($this->folder . '/' . $name . '.jpg'), 'The display copy went too.');
    }

    public function testAThumbnailThatCannotBeWrittenLeavesTheOldOne(): void
    {
        $name = $this->storage->newName();
        $this->storage->store($name, 'display', 'old thumbnail');
        $inTheWay = $this->folder . '/' . $name . '_thumb.jpg.new';
        mkdir($inTheWay);

        $this->assertThrows(\RuntimeException::class, fn () => $this->storage->replaceThumb($name, 'new thumbnail'));
        $this->assertSame('old thumbnail', $this->storage->read($name, true));

        rmdir($inTheWay);
        $this->storage->replaceThumb($name, 'new thumbnail');
        $this->assertSame('new thumbnail', $this->storage->read($name, true));
        $this->assertFalse(is_file($inTheWay), 'Nothing is left beside it.');
    }
}
