<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum ReportReason: string implements TranslatableInterface
{
    case FRAUD = 'fraud';
    case MISLEADING_INFORMATION = 'misleading_information';
    case DUPLICATE = 'duplicate';
    case INAPPROPRIATE_CONTENT = 'inappropriate_content';
    case ALREADY_SOLD = 'already_sold';
    case OTHER = 'other';

    /**
     * French label from translations/enums.fr.yaml (used by the Twig "trans" filter).
     */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('report_reason.'.$this->value, [], 'enums', $locale);
    }
}
