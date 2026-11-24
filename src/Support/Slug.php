<?php

declare(strict_types=1);

namespace App\Support;

use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Turns a label ("Citroën C3 Aircross") into a URL slug ("citroen-c3-aircross").
 * One place for it, because four entities need it.
 */
final class Slug
{
    public static function from(string $text): string
    {
        return (new AsciiSlugger())->slug($text)->lower()->toString();
    }
}
