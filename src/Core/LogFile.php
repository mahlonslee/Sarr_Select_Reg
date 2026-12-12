<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * Keeps a log file from growing without end.
 *
 * When the file has passed its size cap it is renamed to "<name>.1", taking
 * the place of any earlier "<name>.1", and the next entry starts a new file.
 * So a log never takes much more than twice its cap on disk, and the most
 * recent entries before the change are still there to read.
 *
 * Used for storage/logs/php-errors.log (Core\ErrorHandler); the cap is
 * 'logs.max_bytes' in the config.
 */
final class LogFile
{
    /** What is added to the file's name for the one older file that is kept. */
    public const OLD_SUFFIX = '.1';

    /**
     * Set the file aside if it is larger than the cap.
     *
     * Nothing here may stop a request: a file that cannot be renamed (in use,
     * or no permission) is left to grow and tried again on the next request.
     * Two requests at the same moment can both decide to rename; the second
     * then finds nothing to do, or at worst replaces the older file with a
     * few new lines.
     *
     * @param int $maxBytes the cap; 0 or less means no cap
     * @return bool true when the file was set aside
     */
    public static function capSize(string $file, int $maxBytes): bool
    {
        if ($maxBytes <= 0 || !is_file($file)) {
            return false;
        }

        clearstatcache(true, $file);
        if ((int) @filesize($file) <= $maxBytes) {
            return false;
        }

        return @rename($file, $file . self::OLD_SUFFIX);
    }
}
