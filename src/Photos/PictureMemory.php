<?php

declare(strict_types=1);

namespace SarrSelectReg\Photos;

/**
 * Whether PHP may use enough memory to open a picture.
 *
 * An opened picture takes several bytes for every pixel, however small its
 * file is. When that passes PHP's memory_limit, PHP stops on the spot: no
 * exception, no message for the uploader, and the other photos of the same
 * upload are lost with it. So ImageResizer asks here first and refuses the one
 * picture instead.
 *
 * Only PHP's own copy of the GD library counts its pictures against
 * memory_limit. Many Linux hosts use the system's GD, whose pictures are not
 * counted; there nothing is refused.
 */
final class PictureMemory
{
    /**
     * The most bytes a pixel needs while the picture is opened, a little above
     * what was measured on Linux with 48 to 50 megapixel pictures: 4.5 for a
     * JPEG or WebP, 7.1 for a PNG.
     */
    private const BYTES_PER_PIXEL = 5;
    private const BYTES_PER_PIXEL_PNG = 8;

    /** For the display copy, the thumbnail and the JPEG files made from them. */
    private const WORKING_BYTES = 24 * 1024 * 1024;

    /** True when a picture of $pixels pixels can be opened now. */
    public static function allows(int $pixels, int $imageType): bool
    {
        return !GD_BUNDLED
            || self::fits($pixels, $imageType, ini_parse_quantity((string) ini_get('memory_limit')), memory_get_usage());
    }

    /**
     * The calculation on its own, so it can be tested with any limit.
     *
     * @param int $imageType one of PHP's IMAGETYPE_ numbers
     * @param int $limit     memory_limit in bytes; 0 or less = no limit
     * @param int $inUse     bytes in use already
     */
    public static function fits(int $pixels, int $imageType, int $limit, int $inUse): bool
    {
        if ($limit <= 0) {
            return true;
        }
        $perPixel = $imageType === IMAGETYPE_PNG ? self::BYTES_PER_PIXEL_PNG : self::BYTES_PER_PIXEL;

        return $inUse + $pixels * $perPixel + self::WORKING_BYTES <= $limit;
    }
}
