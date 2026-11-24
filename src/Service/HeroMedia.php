<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Lists the homepage hero media that actually exist under public/media/hero/.
 *
 * The hero is a scroll-driven film: the video is exported as a numbered image sequence
 * (frames/frame-0001.webp, frame-0002.webp...) drawn on a canvas as the visitor scrolls.
 * See docs/STORYBOARD_PROMPTS.md for how the files are produced.
 *
 * The files are not committed, so a fresh checkout may have none of them: the template then
 * renders a static hero instead of pointing the browser at missing files.
 */
final class HeroMedia
{
    public const DIRECTORY = 'media/hero';

    private const FRAMES_DIRECTORY = 'frames';
    private const FRAME_GLOB = 'frame-*.webp';
    /** "{n}" is replaced by the 4-digit frame number in assets/home/hero.js. */
    private const FRAME_URL_TEMPLATE = 'frame-{n}.webp';

    /** First frame: shown while the sequence loads. */
    private const START_FRAME = 'hero-start.webp';

    /** Last frame (the studio): shown when the sequence is missing or motion is reduced. */
    private const POSTER_WEBP = 'hero-poster.webp';
    private const POSTER_JPEG = 'hero-poster.jpg';

    public function __construct(
        #[Autowire('%kernel.project_dir%/public')]
        private readonly string $publicDir,
    ) {
    }

    public function frameCount(): int
    {
        $frames = glob($this->absolute(self::FRAMES_DIRECTORY.'/'.self::FRAME_GLOB));

        return false === $frames ? 0 : \count($frames);
    }

    public function hasFrames(): bool
    {
        return $this->frameCount() > 0;
    }

    /**
     * Public path of any frame, with "{n}" standing for the 4-digit frame number (0001, 0002...).
     */
    public function frameUrlTemplate(): string
    {
        return self::DIRECTORY.'/'.self::FRAMES_DIRECTORY.'/'.self::FRAME_URL_TEMPLATE;
    }

    public function startFrame(): ?string
    {
        return $this->exists(self::START_FRAME) ? $this->path(self::START_FRAME) : null;
    }

    /**
     * @return array{webp: ?string, jpeg: ?string}
     */
    public function poster(): array
    {
        return [
            'webp' => $this->exists(self::POSTER_WEBP) ? $this->path(self::POSTER_WEBP) : null,
            'jpeg' => $this->exists(self::POSTER_JPEG) ? $this->path(self::POSTER_JPEG) : null,
        ];
    }

    private function exists(string $file): bool
    {
        return is_file($this->absolute($file));
    }

    private function absolute(string $relative): string
    {
        return $this->publicDir.'/'.self::DIRECTORY.'/'.$relative;
    }

    private function path(string $file): string
    {
        return self::DIRECTORY.'/'.$file;
    }
}
