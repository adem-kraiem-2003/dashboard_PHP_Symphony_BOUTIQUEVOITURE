<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum VehicleCondition: string implements TranslatableInterface
{
    case NEW = 'new';
    case USED = 'used';

    /**
     * French label from translations/enums.fr.yaml (used by the Twig "trans" filter).
     */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('vehicle_condition.'.$this->value, [], 'enums', $locale);
    }
}
