<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum Transmission: string implements TranslatableInterface
{
    case MANUAL = 'manual';
    case AUTOMATIC = 'automatic';

    /**
     * French label from translations/enums.fr.yaml (used by the Twig "trans" filter).
     */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('transmission.'.$this->value, [], 'enums', $locale);
    }
}
