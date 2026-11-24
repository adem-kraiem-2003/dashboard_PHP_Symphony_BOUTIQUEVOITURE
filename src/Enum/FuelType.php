<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum FuelType: string implements TranslatableInterface
{
    case PETROL = 'petrol';
    case DIESEL = 'diesel';
    case HYBRID = 'hybrid';
    case PLUG_IN_HYBRID = 'plug_in_hybrid';
    case ELECTRIC = 'electric';
    case LPG = 'lpg';

    /**
     * French label from translations/enums.fr.yaml (used by the Twig "trans" filter).
     */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('fuel_type.'.$this->value, [], 'enums', $locale);
    }
}
