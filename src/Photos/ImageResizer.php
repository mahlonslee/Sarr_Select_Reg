<?php

declare(strict_types=1);

namespace SarrSelectReg\Photos;

/**
 * Turns an uploaded image file into the two JPEG files the site keeps: a
 * display copy and a square thumbnail (DECISIONS D46, D51). The only class that uses the
 * GD image library.
 *
 * What it does to an upload:
 *   1. checks that it really is a JPEG, PNG or WebP image, not too large,
 *      and with nothing added after the picture (PictureEnd, D161 point 10);
 *   2. scales it down so its longest side is at most DISPLAY_MAX pixels;
 *   3. turns it upright, as the camera recorded it (phones save photos on
 *      their side with a note saying how to turn them);
 *   4. optionally draws the uploader's name in the bottom right corner of
 *      both the display copy and the thumbnail;
 *   5. saves it again as a JPEG. This leaves out everything a camera hides in
 *      the file, including the GPS position. Only the date the camera says
 *      the photo was taken is read first and handed back, as a suggestion.
 *
 * HEIC photos never reach this class: the browser converts them to JPEG
 * before upload (D45, public/assets/js/photo-upload.js).
 */
final class ImageResizer
{
    /** The longest side of the display copy, in pixels. */
    public const DISPLAY_MAX = 2000;

    /** Nothing above this many pixels is opened: it would need too much memory. */
    public const MAX_PIXELS = 50_000_000;

    private const JPEG_QUALITY = 85;

    /** How high the watermark's letters are, as a share of the picture's longest side. */
    private const WATERMARK_SHARE = 0.022;

    /** The same for the thumbnail: larger, because a thumbnail is shown small. */
    private const THUMB_WATERMARK_SHARE = 0.05;

    /** Fonts to try for the watermark, in order; the first that exists is used. */
    private const FONT_FILES = [
        'C:/Windows/Fonts/arialbd.ttf',
        '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
        '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
        '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
        '/Library/Fonts/Arial Bold.ttf',
    ];

    /** @param string|null $fontFile a TrueType font for the watermark, or null to look for a common one */
    public function __construct(private readonly ?string $fontFile = null)
    {
    }

    /**
     * @param string      $path      the uploaded file
     * @param string|null $watermark the name to draw into both pictures, or null for none
     * @return array{display: string, thumb: string, width: int, height: int, taken: ?string} the two JPEG files' bytes,
     *         the display copy's size, and the day the camera says it was taken ('YYYY-MM-DD') or null
     * @throws \InvalidArgumentException with a message for the uploader, when the file cannot be used
     */
    public function process(string $path, ?string $watermark): array
    {
        $info = @getimagesize($path);
        $open = match ($info[2] ?? null) {
            IMAGETYPE_JPEG => 'imagecreatefromjpeg',
            IMAGETYPE_PNG  => 'imagecreatefrompng',
            IMAGETYPE_WEBP => 'imagecreatefromwebp',
            default        => throw new \InvalidArgumentException(
                'is not a JPEG, PNG or WebP image. (An iPhone HEIC photo is converted by this page before it is sent, which needs JavaScript switched on.)'
            ),
        };
        [$width, $height] = $info;
        if ($width < 1 || $height < 1 || $width * $height > self::MAX_PIXELS) {
            throw new \InvalidArgumentException(
                'is too large: ' . number_format($width * $height / 1_000_000, 1) . ' megapixels. The most is '
                . (int) (self::MAX_PIXELS / 1_000_000) . ' megapixels.'
            );
        }

        if (!PictureMemory::allows($width * $height, $info[2])) {
            throw new \InvalidArgumentException(
                'is too large for this server to open: ' . number_format($width * $height / 1_000_000, 1)
                . ' megapixels. Make it smaller and add it again.'
            );
        }

        if (PictureEnd::extraBytes((string) file_get_contents($path), $info[2]) > 0) {
            throw new \InvalidArgumentException(
                'has something added after the picture, so it is not accepted. (Some phones store a short video'
                . ' after a photo, a "motion photo".) Save it again as a plain photo, or take a screenshot of it,'
                . ' and upload that.'
            );
        }

        $source = @$open($path);
        if ($source === false) {
            throw new \InvalidArgumentException('could not be read as an image. The file may be damaged.');
        }

        // Scaled down first, so the turning below works on the small image.
        [$scaledWidth, $scaledHeight] = Photo::fit($width, $height, self::DISPLAY_MAX);
        $display = self::resized($source, $scaledWidth, $scaledHeight);
        unset($source);
        $exif = $info[2] === IMAGETYPE_JPEG ? self::cameraData($path) : [];
        $display = self::upright($display, self::orientation($exif));

        // The thumbnail is the centre square until its uploader frames it (D51). It is made
        // before the watermark is drawn, and gets its own: one shrunk with the picture
        // would be too small to read.
        $thumb = self::square($display, 0.5, 0.5, 1.0);

        if ($watermark !== null && $watermark !== '') {
            $this->drawWatermark($display, $watermark, self::WATERMARK_SHARE);
            $this->drawWatermark($thumb, $watermark, self::THUMB_WATERMARK_SHARE);
        }

        return [
            'display' => self::jpeg($display),
            'thumb'   => self::jpeg($thumb),
            'width'   => imagesx($display),
            'height'  => imagesy($display),
            'taken'   => self::dateTaken($exif),
        ];
    }

    /**
     * A new thumbnail for a photo that is already stored: the chosen square
     * of its display copy (D51).
     *
     * @param string      $displayJpeg the bytes of the display copy
     * @param float       $x           the centre of the square across the picture, 0 (left) to 1 (right)
     * @param float       $y           the same down the picture, 0 (top) to 1 (bottom)
     * @param float       $zoom        1 = the largest square that fits; 2 = half as wide
     * @param string|null $watermark   the name to draw into it, or null for none
     * @throws \InvalidArgumentException when the bytes are not a picture
     */
    public function squareThumb(string $displayJpeg, float $x, float $y, float $zoom, ?string $watermark): string
    {
        $display = @imagecreatefromstring($displayJpeg);
        if ($display === false) {
            throw new \InvalidArgumentException('The stored picture could not be read.');
        }
        $thumb = self::square($display, $x, $y, $zoom);
        if ($watermark !== null && $watermark !== '') {
            $this->drawWatermark($thumb, $watermark, self::THUMB_WATERMARK_SHARE);
        }

        return self::jpeg($thumb);
    }

    /**
     * The square of $image centred on ($x, $y), moved inwards where it would
     * reach over an edge, at most Photo::THUMB_MAX pixels a side.
     */
    private static function square(\GdImage $image, float $x, float $y, float $zoom): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $side = max(1, (int) round(min($width, $height) / max(1.0, $zoom)));
        $left = (int) round(min(max($x * $width - $side / 2, 0), $width - $side));
        $top = (int) round(min(max($y * $height - $side / 2, 0), $height - $side));

        $size = min($side, Photo::THUMB_MAX);
        $square = imagecreatetruecolor($size, $size);
        imagecopyresampled($square, $image, 0, 0, $left, $top, $size, $size, $side, $side);

        return $square;
    }

    /** A copy of $image at the given size, on white (a JPEG has no see-through parts). */
    private static function resized(\GdImage $image, int $width, int $height): \GdImage
    {
        $copy = imagecreatetruecolor($width, $height);
        imagefill($copy, 0, 0, imagecolorallocate($copy, 255, 255, 255));
        imagecopyresampled($copy, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        return $copy;
    }

    /**
     * What the camera wrote into a JPEG file (its EXIF data); empty when there is none.
     *
     * @return array<string, mixed>
     */
    private static function cameraData(string $path): array
    {
        $exif = function_exists('exif_read_data') ? @exif_read_data($path) : false;

        return is_array($exif) ? $exif : [];
    }

    /**
     * How the camera says the picture must be turned: the EXIF "Orientation" number, 1 (upright) to 8.
     *
     * @param array<string, mixed> $exif
     */
    private static function orientation(array $exif): int
    {
        $value = is_scalar($exif['Orientation'] ?? null) ? (int) $exif['Orientation'] : 1;

        return $value >= 1 && $value <= 8 ? $value : 1;
    }

    /**
     * The day the camera says the photo was taken, 'YYYY-MM-DD', or null. A
     * camera writes it as "2026:05:12 14:03:55".
     *
     * @param array<string, mixed> $exif
     */
    private static function dateTaken(array $exif): ?string
    {
        foreach (['DateTimeOriginal', 'DateTimeDigitized', 'DateTime'] as $key) {
            $value = is_string($exif[$key] ?? null) ? $exif[$key] : '';
            if (preg_match('/^(\d{4}):(\d{2}):(\d{2})/', $value, $parts) === 1 && PhotoUploadService::isRealDay("$parts[1]-$parts[2]-$parts[3]")) {
                return "$parts[1]-$parts[2]-$parts[3]";
            }
        }

        return null;
    }

    /** Turn and mirror the image as the EXIF orientation number says. imagerotate() turns anticlockwise. */
    private static function upright(\GdImage $image, int $orientation): \GdImage
    {
        $angle = match ($orientation) {
            3, 4    => 180,
            5, 6    => 270,
            7, 8    => 90,
            default => 0,
        };
        if ($angle !== 0) {
            $image = imagerotate($image, $angle, 0);
        }
        // 2, 4, 5 and 7 are the mirrored forms of 1, 3, 6 and 8.
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        return $image;
    }

    /**
     * Draw the name in the bottom right corner: white letters over a dark
     * shadow, so they read on light and on dark pictures.
     *
     * @param float $share how high the letters are, as a share of the longest side
     */
    private function drawWatermark(\GdImage $image, string $name, float $share): void
    {
        $text = '© ' . $name;
        $width = imagesx($image);
        $height = imagesy($image);
        $white = imagecolorallocatealpha($image, 255, 255, 255, 25);
        $shadow = imagecolorallocatealpha($image, 0, 0, 0, 45);
        $margin = max(6, (int) round(max($width, $height) * 0.012));
        $font = $this->font();

        if ($font !== null) {
            // Smaller when the name would not fit across the picture.
            $size = max(9.0, max($width, $height) * $share);
            $box = imagettfbbox($size, 0, $font, $text);
            $textWidth = $box[2] - $box[0];
            if ($textWidth > $width - 2 * $margin) {
                $size *= ($width - 2 * $margin) / $textWidth;
                $box = imagettfbbox($size, 0, $font, $text);
                $textWidth = $box[2] - $box[0];
            }
            $x = $width - $margin - $textWidth;
            $y = $height - $margin - $box[1];
            $offset = max(1, (int) round($size / 24));
            imagettftext($image, $size, 0, $x + $offset, $y + $offset, $shadow, $font, $text);
            imagettftext($image, $size, 0, $x, $y, $white, $font, $text);

            return;
        }

        // No font file on this computer: GD's built-in letters, which are small and plain ASCII.
        $text = '(c) ' . preg_replace('/[^\x20-\x7E]/', '?', $name);
        $x = max(0, $width - $margin - imagefontwidth(5) * strlen($text));
        $y = max(0, $height - $margin - imagefontheight(5));
        imagestring($image, 5, $x + 1, $y + 1, $text, $shadow);
        imagestring($image, 5, $x, $y, $text, $white);
    }

    private function font(): ?string
    {
        foreach ($this->fontFile !== null ? [$this->fontFile] : self::FONT_FILES as $file) {
            if (is_file($file)) {
                return $file;
            }
        }

        return null;
    }

    private static function jpeg(\GdImage $image): string
    {
        ob_start();
        imagejpeg($image, null, self::JPEG_QUALITY);

        return (string) ob_get_clean();
    }
}
