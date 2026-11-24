<?php

declare(strict_types=1);

namespace App\Exception;

use App\Enum\ReportStatus;

final class InvalidReportStatusTransitionException extends \DomainException
{
    public static function between(ReportStatus $from, ReportStatus $to): self
    {
        return new self(\sprintf('A report cannot go from "%s" to "%s".', $from->value, $to->value));
    }
}
