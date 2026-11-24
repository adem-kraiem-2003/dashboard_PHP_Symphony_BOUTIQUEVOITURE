<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\User;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * What the "personal information" form of the profile page fills in. Nullable properties: the constraints, not
 * a type error, refuse an empty field. The id lets the uniqueness check ignore the member's own account.
 */
#[UniqueEntity(fields: ['email'], entityClass: User::class, identifierFieldNames: ['id'], errorPath: 'email', message: 'user.email_taken')]
final class ProfileData
{
    public ?int $id = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 80)]
    public ?string $firstName = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 80)]
    public ?string $lastName = null;

    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    public ?string $email = null;

    #[Assert\Length(max: 20)]
    #[Assert\Regex(pattern: '/^\+?[0-9 ]{8,20}$/', message: 'Numéro de téléphone invalide.')]
    public ?string $phone = null;
}
