<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum BodyType: string implements TranslatableInterface
{
    case SEDAN = 'sedan';
    case HATCHBACK = 'hatchback';
    case SUV = 'suv';
    case COUPE = 'coupe';
    case CONVERTIBLE = 'convertible';
    case STATION_WAGON = 'station_wagon';
    case MINIVAN = 'minivan';
    case PICKUP = 'pickup';
    case VAN = 'van';

    /**
     * French label from translations/enums.fr.yaml (used by the Twig "trans" filter).
     */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('body_type.'.$this->value, [], 'enums', $locale);
    }
}
