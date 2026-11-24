<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\HeroMedia;
use PHPUnit\Framework\TestCase;

final class HeroMediaTest extends TestCase
{
    private string $publicDir;

    protected function setUp(): void
    {
        $this->publicDir = sys_get_temp_dir().'/autovision-hero-'.bin2hex(random_bytes(6));
        mkdir($this->heroDir().'/frames', 0777, true);
    }

    protected function tearDown(): void
    {
        foreach ([...glob($this->heroDir().'/frames/*') ?: [], ...glob($this->heroDir().'/*.*') ?: []] as $file) {
            unlink($file);
        }
        rmdir($this->heroDir().'/frames');
        rmdir($this->heroDir());
        rmdir($this->publicDir.'/media');
        rmdir($this->publicDir);
    }

    public function testWithoutFilesThereIsNothingToShow(): void
    {
        $media = new HeroMedia($this->publicDir);

        self::assertFalse($media->hasFrames());
        self::assertSame(0, $media->frameCount());
        self::assertNull($media->startFrame());
        self::assertSame(['webp' => null, 'jpeg' => null], $media->poster());
    }

    public function testFramesAreCounted(): void
    {
        foreach (['frame-0001.webp', 'frame-0002.webp', 'frame-0003.webp'] as $frame) {
            file_put_contents($this->heroDir().'/frames/'.$frame, 'x');
        }
        file_put_contents($this->heroDir().'/frames/notes.txt', 'not a frame');

        $media = new HeroMedia($this->publicDir);

        self::assertTrue($media->hasFrames());
        self::assertSame(3, $media->frameCount());
    }

    public function testFrameUrlTemplateUsesAPlaceholderForTheNumber(): void
    {
        self::assertSame('media/hero/frames/frame-{n}.webp', (new HeroMedia($this->publicDir))->frameUrlTemplate());
    }

    public function testStartFrameAndPostersAreFound(): void
    {
        foreach (['hero-start.webp', 'hero-poster.webp', 'hero-poster.jpg'] as $file) {
            file_put_contents($this->heroDir().'/'.$file, 'x');
        }

        $media = new HeroMedia($this->publicDir);

        self::assertSame('media/hero/hero-start.webp', $media->startFrame());
        self::assertSame(['webp' => 'media/hero/hero-poster.webp', 'jpeg' => 'media/hero/hero-poster.jpg'], $media->poster());
    }

    private function heroDir(): string
    {
        return $this->publicDir.'/'.HeroMedia::DIRECTORY;
    }
}
