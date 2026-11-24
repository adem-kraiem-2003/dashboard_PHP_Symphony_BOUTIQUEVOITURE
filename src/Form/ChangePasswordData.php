<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Security\Core\Validator\Constraints as SecurityAssert;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * What the "change password" form fills in. The current password is checked against the signed-in member's
 * own password: knowing it proves that the person at the keyboard is the owner of the account.
 */
final class ChangePasswordData
{
    #[Assert\NotBlank]
    #[SecurityAssert\UserPassword(message: 'profile.wrong_password')]
    public ?string $currentPassword = null;

    #[Assert\NotBlank]
    #[Assert\Length(min: 8, max: 4096)]
    public ?string $newPassword = null;
}
