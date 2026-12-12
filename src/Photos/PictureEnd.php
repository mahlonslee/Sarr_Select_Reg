<?php

declare(strict_types=1);

namespace SarrSelectReg\Photos;

/**
 * Finds where the picture in a JPEG, PNG or WebP file ends, so that an upload
 * with anything added after it (a script, an archive, a second file) can be
 * refused (DECISIONS D161 point 10). The owner chose refusing over cleaning:
 * ImageResizer would save the picture again without the added bytes, but such
 * a file is not what a camera or a phone's photo app makes.
 *
 * Each format says where it ends:
 *   JPEG  the End Of Image marker (FF D9), found by walking the file's
 *         segments and the coded picture data between them, so an FF D9
 *         inside a camera's thumbnail or the picture data is not taken for it;
 *   PNG   the IEND chunk;
 *   WebP  the size written in its RIFF header.
 *
 * A file whose structure cannot be followed (cut short, or not laid out as
 * its format says) is answered with 0: whether it can be read at all is for
 * GD to decide, which gives its own message.
 *
 * Note: a "motion photo" from some phones (a short video stored after the
 * JPEG picture) is refused too; the message tells the uploader what to do.
 */
final class PictureEnd
{
    /**
     * How many bytes the file holds after its picture ends.
     *
     * @param string $bytes     the whole file
     * @param int    $imageType IMAGETYPE_JPEG, IMAGETYPE_PNG or IMAGETYPE_WEBP (from getimagesize())
     * @return int 0 when nothing follows the picture, or when the end cannot be found
     */
    public static function extraBytes(string $bytes, int $imageType): int
    {
        $end = match ($imageType) {
            IMAGETYPE_JPEG => self::jpegEnd($bytes),
            IMAGETYPE_PNG  => self::pngEnd($bytes),
            IMAGETYPE_WEBP => self::webpEnd($bytes),
            default        => null,
        };

        return $end === null ? 0 : strlen($bytes) - $end;
    }

    /** Where the byte after a JPEG's End Of Image marker is, or null. */
    private static function jpegEnd(string $bytes): ?int
    {
        $length = strlen($bytes);
        if ($length < 4 || !str_starts_with($bytes, "\xFF\xD8")) {
            return null;
        }

        $at = 2;
        while ($at < $length) {
            if ($bytes[$at] !== "\xFF") {
                return null;
            }
            // A marker may be preceded by any number of FF fill bytes.
            while ($at < $length && $bytes[$at] === "\xFF") {
                $at++;
            }
            if ($at >= $length) {
                return null;
            }
            $marker = ord($bytes[$at]);
            $at++;

            if ($marker === 0xD9) {
                return $at;
            }
            if ($marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD7)) {
                continue; // markers without a length
            }

            if ($at + 2 > $length) {
                return null;
            }
            $segmentLength = unpack('n', $bytes, $at)[1];
            if ($segmentLength < 2 || $at + $segmentLength > $length) {
                return null;
            }
            $at += $segmentLength;

            if ($marker === 0xDA) {
                // Start Of Scan: the coded picture data follows, up to the next real marker.
                $at = self::scanEnd($bytes, $at);
                if ($at === null) {
                    return null;
                }
            }
        }

        return null;
    }

    /**
     * Where the coded picture data that starts at $at ends: at the next FF that
     * is a marker. Inside the data an FF is followed by 00 (a plain FF byte) or
     * by D0 to D7 (a restart marker), and the data goes on.
     */
    private static function scanEnd(string $bytes, int $at): ?int
    {
        $length = strlen($bytes);
        while (true) {
            $ff = strpos($bytes, "\xFF", $at);
            if ($ff === false || $ff + 1 >= $length) {
                return null;
            }
            $next = ord($bytes[$ff + 1]);
            if ($next === 0x00 || ($next >= 0xD0 && $next <= 0xD7)) {
                $at = $ff + 2;
            } elseif ($next === 0xFF) {
                $at = $ff + 1; // a fill byte before a marker
            } else {
                return $ff;
            }
        }
    }

    /** Where the byte after a PNG's IEND chunk is, or null. */
    private static function pngEnd(string $bytes): ?int
    {
        $length = strlen($bytes);
        $at = 8; // the signature
        while ($at + 8 <= $length) {
            $dataLength = unpack('N', $bytes, $at)[1];
            $type = substr($bytes, $at + 4, 4);
            $at += 12 + $dataLength; // length, type, data, CRC
            if ($at > $length) {
                return null;
            }
            if ($type === 'IEND') {
                return $at;
            }
        }

        return null;
    }

    /** Where a WebP file ends by the size in its RIFF header, or null. */
    private static function webpEnd(string $bytes): ?int
    {
        if (strlen($bytes) < 12 || !str_starts_with($bytes, 'RIFF')) {
            return null;
        }
        $size = unpack('V', $bytes, 4)[1];
        // The header's 8 bytes, the size it gives, and a pad byte when that size is odd.
        $end = 8 + $size + ($size % 2);

        return $end > strlen($bytes) ? null : $end;
    }
}
