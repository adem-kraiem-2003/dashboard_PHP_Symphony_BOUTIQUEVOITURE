<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\DealerProfile;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * What the dealer form fills in (creating the professional space, then editing the public profile). Nullable
 * properties: the constraints, not a type error, refuse an empty field.
 */
final class DealerProfileData
{
    #[Assert\NotBlank(message: 'listing.required')]
    #[Assert\Length(max: 150)]
    public ?string $companyName = null;

    #[Assert\NotBlank(message: 'listing.required')]
    #[Assert\Length(max: 20)]
    #[Assert\Regex(pattern: '/^\+?[0-9 ]{8,20}$/', message: 'Numéro de téléphone invalide.')]
    public ?string $phone = null;

    #[Assert\NotBlank(message: 'listing.required')]
    #[Assert\Length(max: 80)]
    public ?string $city = null;

    #[Assert\Length(max: 255)]
    public ?string $address = null;

    #[Assert\Email]
    #[Assert\Length(max: 180)]
    public ?string $contactEmail = null;

    #[Assert\Url(requireTld: true)]
    #[Assert\Length(max: 255)]
    public ?string $website = null;

    #[Assert\Length(max: 5000)]
    public ?string $description = null;

    /** The logo sent with the form (the controller stores it): a small image, JPEG, PNG or WebP. */
    #[Assert\Image(
        maxSize: '2M',
        mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
        maxPixels: 16_000_000,
    )]
    public ?UploadedFile $logo = null;

    /** When the profile already has a logo: the box "remove my logo" was ticked. */
    public bool $removeLogo = false;

    public static function from(DealerProfile $profile): self
    {
        $data = new self();
        $data->companyName = $profile->getCompanyName();
        $data->phone = $profile->getPhone();
        $data->city = $profile->getCity();
        $data->address = $profile->getAddress();
        $data->contactEmail = $profile->getContactEmail();
        $data->website = $profile->getWebsite();
        $data->description = $profile->getDescription();

        return $data;
    }

    /**
     * Copies the values into a profile. The address of the public page (the slug) is not touched here.
     */
    public function copyTo(DealerProfile $profile): void
    {
        $slug = $profile->getSlug();
        $profile->setCompanyName((string) $this->companyName);
        // Renaming the company must not change the address of its page: the slug stays the one it got when it was created.
        $profile->setSlug($slug);
        $profile->setPhone((string) $this->phone)
            ->setCity((string) $this->city)
            ->setAddress($this->blankToNull($this->address))
            ->setContactEmail($this->blankToNull($this->contactEmail))
            ->setWebsite($this->blankToNull($this->website))
            ->setDescription($this->blankToNull($this->description));
    }

    private function blankToNull(?string $value): ?string
    {
        return '' === trim((string) $value) ? null : trim((string) $value);
    }
}
