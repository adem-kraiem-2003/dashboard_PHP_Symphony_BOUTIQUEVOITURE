<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum SellerType: string implements TranslatableInterface
{
    case PRIVATE = 'private';
    case DEALER = 'dealer';

    /**
     * French label from translations/enums.fr.yaml (used by the Twig "trans" filter).
     */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('seller_type.'.$this->value, [], 'enums', $locale);
    }
}
