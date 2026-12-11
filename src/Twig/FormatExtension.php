<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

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

    public function grouped(int $value): string
    {
        $this->formatter ??= new \NumberFormatter('fr_FR', \NumberFormatter::DECIMAL);
        $this->formatter->setAttribute(\NumberFormatter::FRACTION_DIGITS, 0);

        return (string) $this->formatter->format($value);
    }
}
