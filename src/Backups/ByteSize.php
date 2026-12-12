<?php

declare(strict_types=1);

namespace SarrSelectReg\Backups;

/**
 * A size in bytes as people read it, for the backup tool and the Backups page.
 */
final class ByteSize
{
    /** "512 bytes", "3.4 KB", "10.2 MB", "1.3 GB". */
    public static function inWords(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' bytes';
        }
        foreach (['KB', 'MB'] as $power => $unit) {
            if ($bytes < 1024 ** ($power + 2)) {
                return number_format($bytes / 1024 ** ($power + 1), 1) . ' ' . $unit;
            }
        }

        return number_format($bytes / 1024 ** 3, 1) . ' GB';
    }
}
