<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Stores the photos of listings, and (a second instance of this class, see config/services.yaml) the logos of dealers.
 *
 * A photo sent by a visitor is never kept as it is: it is decoded, straightened (phones record the
 * orientation in the file), shrunk to 1600 px and written again as WebP under a name chosen by the server.
 * Writing it again drops everything that is not pixels (metadata, GPS position, code hidden in the file).
 */
final class ListingPhotoStorage
{
    /** Longest side of a stored photo, in pixels, unless the service says otherwise (a logo is smaller). */
    private const MAX_SIDE = 1600;

    private const WEBP_QUALITY = 82;

    public function __construct(
        #[Autowire('%app.listing_photos_dir%')]
        private readonly string $directory,
        private readonly int $maxSide = self::MAX_SIDE,
    ) {
    }

    /**
     * @return string the file name to keep in ListingImage (the file lives in the photos folder)
     *
     * @throws \InvalidArgumentException when the file cannot be read as an image
     */
    public function store(UploadedFile $photo): string
    {
        $contents = @file_get_contents($photo->getPathname());
        $image = false === $contents ? false : @imagecreatefromstring($contents);
        if (false === $image) {
            throw new \InvalidArgumentException('The file is not an image that can be read.');
        }

        $angle = match ($this->jpegOrientation($contents)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if (0 !== $angle) {
            $image = imagerotate($image, $angle, 0) ?: $image;
        }

        $longest = max(imagesx($image), imagesy($image));
        if ($longest > $this->maxSide) {
            $ratio = $this->maxSide / $longest;
            $image = imagescale($image, (int) round(imagesx($image) * $ratio), (int) round(imagesy($image) * $ratio)) ?: $image;
        }
        // WebP cannot be written from a palette image (some PNG and GIF files).
        if (!imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        // A logo is often a PNG with a transparent background: keep the transparency in the WebP file.
        imagealphablending($image, false);
        imagesavealpha($image, true);

        if (!is_dir($this->directory) && !@mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('The photos folder cannot be created.');
        }

        $filename = bin2hex(random_bytes(16)).'.webp';
        if (!imagewebp($image, $this->directory.'/'.$filename, self::WEBP_QUALITY)) {
            throw new \RuntimeException('The photo cannot be written.');
        }

        return $filename;
    }

    /**
     * Deletes a stored photo. A name that is not a plain file name is ignored.
     */
    public function delete(string $filename): void
    {
        if (basename($filename) !== $filename) {
            return;
        }

        $path = $this->directory.'/'.$filename;
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * The orientation (1 to 8) recorded in the EXIF block of a JPEG file, 1 when there is none.
     * Only the first application block is read: that is where cameras and phones write it.
     */
    private function jpegOrientation(string $contents): int
    {
        if (!str_starts_with($contents, "\xFF\xD8")) {
            return 1;
        }

        $position = 2;
        $length = \strlen($contents);
        while ($position + 4 <= $length && "\xFF" === $contents[$position]) {
            $marker = \ord($contents[$position + 1]);
            $size = unpack('n', substr($contents, $position + 2, 2))[1];

            // 0xE1 is the block that holds the EXIF data, which starts with "Exif" and two zero bytes.
            if (0xE1 === $marker && "Exif\0\0" === substr($contents, $position + 4, 6)) {
                return $this->orientationInTiff(substr($contents, $position + 10, $size - 8));
            }
            // Start of the image data: no metadata block can follow.
            if (0xDA === $marker) {
                break;
            }
            $position += 2 + $size;
        }

        return 1;
    }

    /**
     * Reads tag 0x0112 (orientation) in the first directory of a TIFF structure.
     */
    private function orientationInTiff(string $tiff): int
    {
        if (\strlen($tiff) < 8) {
            return 1;
        }

        $short = 'II' === substr($tiff, 0, 2) ? 'v' : 'n';
        $long = 'II' === substr($tiff, 0, 2) ? 'V' : 'N';
        $directory = unpack($long, substr($tiff, 4, 4))[1];
        if ($directory + 2 > \strlen($tiff)) {
            return 1;
        }

        $entries = unpack($short, substr($tiff, $directory, 2))[1];
        for ($index = 0; $index < $entries; ++$index) {
            $entry = $directory + 2 + $index * 12;
            if ($entry + 12 > \strlen($tiff)) {
                break;
            }
            if (0x0112 === unpack($short, substr($tiff, $entry, 2))[1]) {
                $value = unpack($short, substr($tiff, $entry + 8, 2))[1];

                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }

        return 1;
    }
}
