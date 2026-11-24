<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\User;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * What the registration form fills in. The controller then builds the real User from it
 * (the User needs valid values from the start, so it is not used as the form's data).
 *
 * The properties accept null because a form puts null in a field left empty: it is the NotBlank
 * constraints that refuse it, so the visitor sees a message instead of an error page.
 */
#[UniqueEntity(fields: ['email'], entityClass: User::class, errorPath: 'email', message: 'user.email_taken')]
final class RegistrationData
{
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

    #[Assert\NotBlank]
    #[Assert\Length(min: 8, max: 4096)]
    public ?string $plainPassword = null;
}
