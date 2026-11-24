<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum ReportStatus: string implements TranslatableInterface
{
    case OPEN = 'open';
    case IN_REVIEW = 'in_review';
    case RESOLVED = 'resolved';
    case DISMISSED = 'dismissed';

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::OPEN => [self::IN_REVIEW, self::RESOLVED, self::DISMISSED],
            self::IN_REVIEW => [self::RESOLVED, self::DISMISSED],
            self::RESOLVED, self::DISMISSED => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return \in_array($target, $this->allowedTransitions(), true);
    }

    /**
     * French label from translations/enums.fr.yaml (used by the Twig "trans" filter).
     */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('report_status.'.$this->value, [], 'enums', $locale);
    }
}
