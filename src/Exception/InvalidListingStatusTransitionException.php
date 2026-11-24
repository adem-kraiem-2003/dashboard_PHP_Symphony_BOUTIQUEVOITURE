<?php

declare(strict_types=1);

namespace App\Exception;

use App\Enum\ListingStatus;

final class InvalidListingStatusTransitionException extends \DomainException
{
    public static function between(ListingStatus $from, ListingStatus $to): self
    {
        return new self(\sprintf('A listing cannot go from "%s" to "%s".', $from->value, $to->value));
    }
}
