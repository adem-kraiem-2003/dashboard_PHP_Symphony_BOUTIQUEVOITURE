<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Security\Core\Validator\Constraints as SecurityAssert;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * What the "deactivate my account" form fills in: the password, to be sure the owner really wants it.
 */
final class DeactivateAccountData
{
    #[Assert\NotBlank]
    #[SecurityAssert\UserPassword(message: 'profile.wrong_password')]
    public ?string $password = null;
}
