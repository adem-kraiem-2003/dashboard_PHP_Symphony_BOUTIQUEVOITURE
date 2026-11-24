<?php

declare(strict_types=1);

namespace App\Twig;

use App\Catalog\ReferenceCatalogue;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Small helpers for the templates. Number formatting for the French interface: "520 000" for prices (TND) and mileages (km).
 * The thousands separator is the narrow no-break space used by French typography, so a figure
 * never breaks across two lines.
 */
final class FormatExtension extends AbstractExtension
{
    private ?\NumberFormatter $formatter = null;

    public function getFilters(): array
    {
        return [
            new TwigFilter('grouped', $this->grouped(...)),
        ];
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('color_swatch', $this->colorSwatch(...)),
        ];
    }

    /**
     * The colour of a swatch for a colour name ("Rouge" gives "#c8202f"); null when the name is not in the list
     * (a listing written before the list existed keeps its own word).
     */
    public function colorSwatch(?string $name): ?string
    {
        return null === $name ? null : (ReferenceCatalogue::COLORS[$name] ?? null);
    }

    public function grouped(int $value): string
    {
        $this->formatter ??= new \NumberFormatter('fr_FR', \NumberFormatter::DECIMAL);
        $this->formatter->setAttribute(\NumberFormatter::FRACTION_DIGITS, 0);

        return (string) $this->formatter->format($value);
    }
}
