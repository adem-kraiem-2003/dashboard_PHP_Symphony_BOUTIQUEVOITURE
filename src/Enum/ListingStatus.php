<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Life cycle of a listing. PUBLISHED can only be reached from PENDING (moderation)
 * or SUSPENDED (reactivation by a moderator).
 */
enum ListingStatus: string implements TranslatableInterface
{
    case DRAFT = 'draft';
    case PENDING = 'pending';
    case PUBLISHED = 'published';
    case REJECTED = 'rejected';
    case SOLD = 'sold';
    case SUSPENDED = 'suspended';
    case EXPIRED = 'expired';

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::DRAFT => [self::PENDING],
            self::PENDING => [self::PUBLISHED, self::REJECTED, self::DRAFT],
            self::REJECTED => [self::PENDING, self::DRAFT],
            self::PUBLISHED => [self::SOLD, self::SUSPENDED, self::EXPIRED, self::PENDING],
            self::SUSPENDED => [self::PUBLISHED],
            self::EXPIRED => [self::PENDING],
            self::SOLD => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return \in_array($target, $this->allowedTransitions(), true);
    }

    /**
     * Whether the listing is visible in the public catalogue.
     */
    public function isPubliclyVisible(): bool
    {
        return self::PUBLISHED === $this;
    }

    /**
     * French label from translations/enums.fr.yaml (used by the Twig "trans" filter).
     */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('listing_status.'.$this->value, [], 'enums', $locale);
    }
}
