<?php

declare(strict_types=1);

namespace App\Exception;

final class SelfMessagingNotAllowedException extends \DomainException
{
    public function __construct()
    {
        parent::__construct('A seller cannot start a conversation about their own listing.');
    }
}
