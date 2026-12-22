<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Photos;

use SarrSelectReg\Photos\ImageResizer;
use SarrSelectReg\Photos\PictureEnd;
use SarrSelectReg\Tests\TestCase;

/**
 * What ImageResizer makes of an uploaded image file (DECISIONS D46). The
 * sample images are drawn here, with GD, into temporary files.
 */
final class ImageResizerTest extends TestCase
{
    /** @var list<string> temporary files to delete */
    private array $files = [];

    public function tearDown(): void
    {
        array_map('unlink', array_filter($this->files, 'is_file'));
        $this->files = [];
    }

    public function testALargePhotoIsScaledDownAndGetsAThumbnail(): void
    {
        $result = (new ImageResizer())->process($this->image(3000, 1500, 'jpeg'), null);

        $this->assertSame([2000, 1000], [$result['width'], $result['height']]);
        $display = getimagesizefromstring($result['display']);
        $thumb = getimagesizefromstring($result['thumb']);
        $this->assertSame([2000, 1000, IMAGETYPE_JPEG], [$display[0], $display[1], $display[2]]);
        $this->assertSame([400, 400, IMAGETYPE_JPEG], [$thumb[0], $thumb[1], $thumb[2]], 'The thumbnail is a square (D51).');
    }

    public function testASmallPhotoIsNotEnlargedAndPngAndWebpAreAccepted(): void
    {
        foreach (['png', 'webp'] as $format) {
            $result = (new ImageResizer())->process($this->image(300, 200, $format), null);
            $this->assertSame([300, 200], [$result['width'], $result['height']], $format);
            $this->assertSame(IMAGETYPE_JPEG, getimagesizefromstring($result['display'])[2], "$format is saved as a JPEG.");
            $this->assertSame([200, 200], array_slice(getimagesizefromstring($result['thumb']), 0, 2), $format);
        }
    }

    public function testAPhotoTakenOnItsSideIsTurnedUprightAndLosesItsHiddenData(): void
    {
        // 40 wide, 20 high: red on the left, blue on the right, marked "turn a quarter clockwise
        // to view" and "taken 12 May 2026".
        $path = $this->image(40, 20, 'jpeg');
        self::addCameraData($path, 6, '2026:05:12 14:03:55');
        $this->assertSame(6, exif_read_data($path)['Orientation'], 'The sample file carries the orientation.');

        $result = (new ImageResizer())->process($path, null);

        $this->assertSame('2026-05-12', $result['taken'], 'The day it was taken is handed back (D70).');
        $this->assertSame([20, 40], [$result['width'], $result['height']]);
        $image = imagecreatefromstring($result['display']);
        $top = imagecolorsforindex($image, imagecolorat($image, 10, 5));
        $bottom = imagecolorsforindex($image, imagecolorat($image, 10, 35));
        $this->assertTrue($top['red'] > 150 && $top['blue'] < 100, 'What was on the left is now at the top.');
        $this->assertTrue($bottom['blue'] > 150 && $bottom['red'] < 100, 'What was on the right is now at the bottom.');
        $this->assertFalse(str_contains($result['display'], 'Exif'), 'The saved copy carries no camera data.');
        $this->assertFalse(str_contains($result['thumb'], 'Exif'));
    }

    public function testTheThumbnailIsTheChosenSquareOfThePicture(): void
    {
        // Red on the left half, blue on the right half.
        $resizer = new ImageResizer();
        $display = $resizer->process($this->image(800, 400, 'jpeg'), null)['display'];
        $colourAt = static function (string $jpeg, int $x, int $y): array {
            $image = imagecreatefromstring($jpeg);

            return imagecolorsforindex($image, imagecolorat($image, $x, $y));
        };

        $left = $resizer->squareThumb($display, 0.0, 0.5, 1.0, null);
        $this->assertSame([400, 400], array_slice(getimagesizefromstring($left), 0, 2));
        $this->assertTrue($colourAt($left, 390, 200)['red'] > 150, 'A square at the left edge is pushed back inside: all red.');

        $right = $resizer->squareThumb($display, 1.0, 0.5, 1.0, null);
        $this->assertTrue($colourAt($right, 10, 200)['blue'] > 150, 'At the right edge: all blue.');

        // Zoomed in on the middle: half red, half blue, and never larger than the part it shows.
        $middle = $resizer->squareThumb($display, 0.5, 0.5, 4.0, null);
        $this->assertSame([100, 100], array_slice(getimagesizefromstring($middle), 0, 2));
        $this->assertTrue($colourAt($middle, 10, 50)['red'] > 150 && $colourAt($middle, 90, 50)['blue'] > 150);

        $this->assertTrue($left !== $resizer->squareThumb($display, 0.0, 0.5, 1.0, 'Gus Grower'), 'The name is drawn on it again (D72).');
    }

    public function testTheWatermarkUsesTheFontThatComesWithTheSite(): void
    {
        $font = dirname(__DIR__, 2) . '/src/Photos/fonts/DejaVuSans-Bold.ttf';
        $this->assertTrue(is_file($font), 'The font file is missing.');
        $this->assertTrue(is_file(dirname($font) . '/LICENSE'), 'The font may only be passed on with its licence.');

        $path = $this->image(800, 600, 'jpeg');
        $this->assertSame(
            sha1((new ImageResizer($font))->process($path, 'Zoë Müller')['display']),
            sha1((new ImageResizer())->process($path, 'Zoë Müller')['display'])
        );
    }

    public function testTheWatermarkIsDrawnIntoTheDisplayCopyAndTheThumbnail(): void
    {
        $path = $this->image(800, 600, 'jpeg');
        $plain = (new ImageResizer())->process($path, null);
        $marked = (new ImageResizer())->process($path, 'Gus Grower');

        $this->assertTrue($plain['display'] !== $marked['display'], 'The name changes the picture.');
        $this->assertTrue($plain['thumb'] !== $marked['thumb'], 'And the thumbnail (D72).');
        $this->assertSame([400, 400], array_slice(getimagesizefromstring($marked['thumb']), 0, 2));

        // Without a font file the built-in letters are used instead of failing.
        $fallback = (new ImageResizer('/no/such/font.ttf'))->process($path, 'Gus Grower');
        $this->assertTrue($plain['display'] !== $fallback['display']);
    }

    public function testAFileThatIsNotAnAcceptedImageIsRefused(): void
    {
        $text = $this->tempFile();
        file_put_contents($text, 'Not a picture at all.');
        $error = $this->assertThrows(\InvalidArgumentException::class, fn () => (new ImageResizer())->process($text, null));
        $this->assertTrue(str_contains($error->getMessage(), 'is not a JPEG, PNG or WebP image'));

        $gif = $this->tempFile();
        imagegif(imagecreatetruecolor(10, 10), $gif);
        $this->assertThrows(\InvalidArgumentException::class, fn () => (new ImageResizer())->process($gif, null));
    }

    public function testAnImageOfTooManyPixelsIsRefusedBeforeItIsOpened(): void
    {
        // Only the start of a PNG file, saying it is 10000 by 6000: enough to read its size from.
        $header = 'IHDR' . pack('N2', 10000, 6000) . "\x08\x02\x00\x00\x00";
        $path = $this->tempFile();
        file_put_contents($path, "\x89PNG\r\n\x1A\n" . pack('N', 13) . $header . pack('N', crc32($header)));

        $error = $this->assertThrows(\InvalidArgumentException::class, fn () => (new ImageResizer())->process($path, null));
        $this->assertTrue(str_contains($error->getMessage(), 'is too large: 60.0 megapixels'), $error->getMessage());
    }

    public function testAPictureWithSomethingAddedAfterItIsRefused(): void
    {
        // D161 point 10: refused, not cleaned and accepted.
        foreach (['jpeg', 'png', 'webp'] as $format) {
            $path = $this->image(60, 40, $format);
            file_put_contents($path, '<?php echo "hello"; ?>', FILE_APPEND);

            $error = $this->assertThrows(\InvalidArgumentException::class, fn () => (new ImageResizer())->process($path, null));
            $this->assertTrue(str_contains($error->getMessage(), 'has something added after the picture'), $format);
        }
    }

    public function testThePictureEndIsFoundInEachFormat(): void
    {
        foreach (['jpeg' => IMAGETYPE_JPEG, 'png' => IMAGETYPE_PNG, 'webp' => IMAGETYPE_WEBP] as $format => $type) {
            $bytes = (string) file_get_contents($this->image(60, 40, $format));
            $this->assertSame(0, PictureEnd::extraBytes($bytes, $type), "A plain $format.");
            $this->assertSame(5, PictureEnd::extraBytes($bytes . 'extra', $type), "$format with five bytes added.");
            // A file cut short is left to GD to judge.
            $this->assertSame(0, PictureEnd::extraBytes(substr($bytes, 0, 30), $type), "$format cut short.");
        }

        // Camera data before the picture, and a second End Of Image marker inside it, do not end it early.
        $path = $this->image(60, 40, 'jpeg');
        self::addCameraData($path, 1, '2026:05:12 14:03:55');
        $jpeg = (string) file_get_contents($path);
        $withMarker = substr($jpeg, 0, 2) . "\xFF\xFE" . pack('n', 6) . "\xFF\xD9\xFF\xD9" . substr($jpeg, 2);
        $this->assertSame(0, PictureEnd::extraBytes($withMarker, IMAGETYPE_JPEG));
        $this->assertSame(['width' => 60, 'height' => 40], array_intersect_key((new ImageResizer())->process($path, null), ['width' => 0, 'height' => 0]));
    }

    public function testAPhotoWithoutACameraDateOrWithAnImpossibleOneHasNoDate(): void
    {
        $this->assertSame(null, (new ImageResizer())->process($this->image(40, 20, 'jpeg'), null)['taken']);
        $this->assertSame(null, (new ImageResizer())->process($this->image(40, 20, 'png'), null)['taken']);

        $unset = $this->image(40, 20, 'jpeg');
        self::addCameraData($unset, 1, '0000:00:00 00:00:00');
        $this->assertSame(null, (new ImageResizer())->process($unset, null)['taken'], 'A camera whose clock was never set.');
    }

    /**
     * Write camera data (EXIF) into a JPEG file: how to turn it, and when it was taken.
     * Public so that the page tests can make such a file too.
     */
    public static function addCameraData(string $path, int $orientation, string $dateTime): void
    {
        $jpeg = file_get_contents($path);
        // A TIFF block with two entries: Orientation (0x0112) and DateTime (0x0132), whose
        // 20 bytes of text follow the entries, 38 bytes from the block's start.
        $tiff = "MM\x00\x2A\x00\x00\x00\x08" . "\x00\x02"
            . "\x01\x12\x00\x03\x00\x00\x00\x01" . pack('n', $orientation) . "\x00\x00"
            . "\x01\x32\x00\x02\x00\x00\x00\x14" . pack('N', 38)
            . "\x00\x00\x00\x00" . $dateTime . "\0";
        $exif = "Exif\0\0" . $tiff;
        file_put_contents($path, substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2));
    }

    /** A picture file of that size: red on its left half, blue on its right. */
    private function image(int $width, int $height, string $format): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2) - 1, $height, imagecolorallocate($image, 220, 20, 20));
        imagefilledrectangle($image, intdiv($width, 2), 0, $width, $height, imagecolorallocate($image, 20, 20, 220));
        $path = $this->tempFile();
        match ($format) {
            'jpeg' => imagejpeg($image, $path, 95),
            'png'  => imagepng($image, $path),
            'webp' => imagewebp($image, $path),
        };

        return $path;
    }

    private function tempFile(): string
    {
        return $this->files[] = (string) tempnam(sys_get_temp_dir(), 'sarrimg');
    }
}
