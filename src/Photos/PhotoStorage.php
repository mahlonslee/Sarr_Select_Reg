<?php

declare(strict_types=1);

namespace SarrSelectReg\Photos;

/**
 * The photo files on disk. Each photo is two JPEG files in one folder:
 * <name>.jpg (the display copy) and <name>_thumb.jpg (the thumbnail).
 *
 * The folder is storage/photos, which the web server does not serve; the
 * files reach a browser only through PhotoController. The names are random,
 * so nothing about a photo can be read from its file name.
 */
final class PhotoStorage
{
    public function __construct(private readonly string $folder)
    {
    }

    /** A new random file name (without ".jpg"). */
    public function newName(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * Write the two files of one photo, or neither.
     *
     * @throws \RuntimeException when the folder cannot be written to or the disk is full
     */
    public function store(string $name, string $displayJpeg, string $thumbJpeg): void
    {
        if (!is_dir($this->folder) && !mkdir($this->folder, 0775, true) && !is_dir($this->folder)) {
            throw new \RuntimeException('The photo folder could not be made: ' . $this->folder);
        }
        try {
            $this->write($this->path($name, false), $displayJpeg);
            $this->write($this->path($name, true), $thumbJpeg);
        } catch (\RuntimeException $error) {
            $this->delete($name);
            throw $error;
        }
    }

    /**
     * Put a new thumbnail in place of a photo's old one (after it was framed).
     * It is written beside the old one first, so a full disk leaves the old
     * one as it was.
     *
     * @throws \RuntimeException when the file cannot be written
     */
    public function replaceThumb(string $name, string $thumbJpeg): void
    {
        $path = $this->path($name, true);
        $new = $path . '.new';
        try {
            $this->write($new, $thumbJpeg);
            if (!@rename($new, $path)) {
                throw new \RuntimeException('A thumbnail could not be replaced in ' . $this->folder);
            }
        } finally {
            // Only still there when something above failed.
            if (is_file($new)) {
                unlink($new);
            }
        }
    }

    /** The bytes of a photo's display copy or thumbnail, or null when the file is missing. */
    public function read(string $name, bool $thumb): ?string
    {
        $path = $this->path($name, $thumb);
        $bytes = is_file($path) ? file_get_contents($path) : false;

        return $bytes === false ? null : $bytes;
    }

    /** Delete both files of one photo. A file that is already gone is not an error. */
    public function delete(string $name): void
    {
        foreach ([false, true] as $thumb) {
            $path = $this->path($name, $thumb);
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /**
     * Write one whole file. PHP only warns when the disk fills up part way;
     * the warning is silenced and the number of bytes written is checked.
     *
     * @throws \RuntimeException
     */
    private function write(string $path, string $bytes): void
    {
        if (@file_put_contents($path, $bytes, LOCK_EX) !== strlen($bytes)) {
            throw new \RuntimeException('A photo file could not be written in ' . $this->folder);
        }
    }

    private function path(string $name, bool $thumb): string
    {
        // Names come from newName() by way of the database; refuse anything else
        // rather than let a bad row point outside the folder.
        if (preg_match('/\A[0-9a-f]{32}\z/', $name) !== 1) {
            throw new \InvalidArgumentException('Not a photo file name.');
        }

        return $this->folder . '/' . $name . ($thumb ? '_thumb' : '') . '.jpg';
    }
}
