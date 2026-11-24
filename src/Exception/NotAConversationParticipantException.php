<?php

declare(strict_types=1);

namespace App\Exception;

final class NotAConversationParticipantException extends \DomainException
{
    public function __construct()
    {
        parent::__construct('Only the buyer and the seller can take part in this conversation.');
    }
}
