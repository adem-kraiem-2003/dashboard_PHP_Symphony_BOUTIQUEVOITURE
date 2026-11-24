<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\ListingPhotoStorage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The storage of listing photos works on real image files (GD) in a temporary folder.
 */
final class ListingPhotoStorageTest extends TestCase
{
    private string $folder;
    private ListingPhotoStorage $storage;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir().'/autovision-photos-'.bin2hex(random_bytes(4));
        $this->storage = new ListingPhotoStorage($this->folder);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->folder.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->folder);
        foreach (glob(sys_get_temp_dir().'/autovision-source-*') ?: [] as $file) {
            @unlink($file);
        }
    }

    public function testPhotoIsStoredAsWebpUnderANameChosenByTheServer(): void
    {
        $filename = $this->storage->store($this->upload($this->png(300, 200), 'Mon Selfie.PNG'));

        self::assertMatchesRegularExpression('/^[0-9a-f]{32}\.webp$/', $filename);
        $info = getimagesize($this->folder.'/'.$filename);
        self::assertSame('image/webp', $info['mime']);
        self::assertSame([300, 200], [$info[0], $info[1]]);
    }

    public function testTwoPhotosNeverShareAFile(): void
    {
        $first = $this->storage->store($this->upload($this->png(50, 50)));
        $second = $this->storage->store($this->upload($this->png(50, 50)));

        self::assertNotSame($first, $second);
    }

    public function testLargePhotoIsShrunkToTheLongestSideLimitKeepingItsProportions(): void
    {
        $filename = $this->storage->store($this->upload($this->png(3200, 1600)));

        $info = getimagesize($this->folder.'/'.$filename);
        self::assertSame([1600, 800], [$info[0], $info[1]]);
    }

    public function testSmallPhotoIsNotEnlarged(): void
    {
        $filename = $this->storage->store($this->upload($this->png(400, 300)));

        $info = getimagesize($this->folder.'/'.$filename);
        self::assertSame([400, 300], [$info[0], $info[1]]);
    }

    public function testAStorageForLogosShrinksToItsOwnLimit(): void
    {
        $logos = new ListingPhotoStorage($this->folder, 400);

        $filename = $logos->store($this->upload($this->png(1200, 600)));

        $info = getimagesize($this->folder.'/'.$filename);
        self::assertSame([400, 200], [$info[0], $info[1]]);
    }

    public function testTransparentPixelsOfALogoStayTransparent(): void
    {
        $image = imagecreatetruecolor(60, 60);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledrectangle($image, 20, 20, 40, 40, imagecolorallocatealpha($image, 200, 30, 30, 0));

        $filename = $this->storage->store($this->upload($this->encode($image, 'png'), 'logo.png'));

        $stored = imagecreatefromwebp($this->folder.'/'.$filename);
        self::assertGreaterThan(100, (imagecolorat($stored, 2, 2) >> 24) & 0x7F, 'The corner of the logo is still transparent.');
        self::assertSame(0, (imagecolorat($stored, 30, 30) >> 24) & 0x7F, 'The drawing itself is opaque.');
    }

    public function testPalettePngIsAccepted(): void
    {
        $image = imagecreate(60, 40);
        imagecolorallocate($image, 200, 30, 30);

        $filename = $this->storage->store($this->upload($this->encode($image, 'png')));

        self::assertFileExists($this->folder.'/'.$filename);
    }

    /**
     * A phone records "turn this photo a quarter" in the file instead of turning the pixels.
     */
    public function testJpegRecordedSidewaysIsStraightened(): void
    {
        $landscape = $this->jpegWithOrientation(40, 20, 6);

        $filename = $this->storage->store($this->upload($landscape, 'photo.jpg'));

        $info = getimagesize($this->folder.'/'.$filename);
        self::assertSame([20, 40], [$info[0], $info[1]], 'The photo is now upright (taller than wide).');
    }

    public function testJpegWithoutOrientationIsLeftAsItIs(): void
    {
        $filename = $this->storage->store($this->upload($this->jpegWithOrientation(40, 20, null), 'photo.jpg'));

        $info = getimagesize($this->folder.'/'.$filename);
        self::assertSame([40, 20], [$info[0], $info[1]]);
    }

    public function testFileThatIsNotAnImageIsRefused(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'autovision-source-');
        file_put_contents($path, '<?php echo "not a picture";');

        $this->expectException(\InvalidArgumentException::class);

        $this->storage->store(new UploadedFile($path, 'virus.png', 'image/png', null, true));
    }

    public function testNothingIsWrittenWhenThePhotoIsRefused(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'autovision-source-');
        file_put_contents($path, 'plain text');

        try {
            $this->storage->store(new UploadedFile($path, 'a.png', 'image/png', null, true));
        } catch (\InvalidArgumentException) {
        }

        self::assertSame([], glob($this->folder.'/*') ?: []);
    }

    public function testDeleteRemovesAStoredPhoto(): void
    {
        $filename = $this->storage->store($this->upload($this->png(50, 50)));

        $this->storage->delete($filename);

        self::assertFileDoesNotExist($this->folder.'/'.$filename);
    }

    public function testDeleteIgnoresAnythingThatIsNotAPlainFileName(): void
    {
        $outside = tempnam(sys_get_temp_dir(), 'autovision-source-');
        $this->storage->store($this->upload($this->png(50, 50)));

        $this->storage->delete('../'.basename($outside));

        self::assertFileExists($outside);
    }

    public function testDeletingAMissingPhotoIsHarmless(): void
    {
        $this->storage->delete('does-not-exist.webp');

        $this->addToAssertionCount(1);
    }

    // ------------------------------------------------------------------ helpers

    private function upload(string $path, string $clientName = 'photo.png'): UploadedFile
    {
        return new UploadedFile($path, $clientName, null, null, true);
    }

    private function png(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, 0xCC2233);

        return $this->encode($image, 'png');
    }

    /**
     * @return string path of a temporary file holding the encoded image
     */
    private function encode(\GdImage $image, string $format): string
    {
        $path = tempnam(sys_get_temp_dir(), 'autovision-source-');
        'jpeg' === $format ? imagejpeg($image, $path) : imagepng($image, $path);

        return $path;
    }

    /**
     * A JPEG file of the given size, with an EXIF block recording the orientation (nothing when null).
     */
    private function jpegWithOrientation(int $width, int $height, ?int $orientation): string
    {
        $path = $this->encode(imagecreatetruecolor($width, $height), 'jpeg');
        if (null === $orientation) {
            return $path;
        }

        // TIFF structure, big-endian: header, one directory with one entry (tag 0x0112, type SHORT, count 1, value).
        $tiff = "MM\x00\x2A\x00\x00\x00\x08"
            ."\x00\x01"
            ."\x01\x12\x00\x03\x00\x00\x00\x01".pack('n', $orientation)."\x00\x00"
            ."\x00\x00\x00\x00";
        $payload = "Exif\x00\x00".$tiff;
        $block = "\xFF\xE1".pack('n', \strlen($payload) + 2).$payload;

        $jpeg = (string) file_get_contents($path);
        file_put_contents($path, substr($jpeg, 0, 2).$block.substr($jpeg, 2));

        return $path;
    }
}
