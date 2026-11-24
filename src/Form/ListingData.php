<?php

declare(strict_types=1);

namespace App\Form;

use App\Catalog\ReferenceCatalogue;
use App\Entity\CarListing;
use App\Entity\CarModel;
use App\Enum\BodyType;
use App\Enum\FuelType;
use App\Enum\Transmission;
use App\Enum\VehicleCondition;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * What the publish-a-listing form fills in (the CarListing needs valid values from the start, so it is
 * not the form's data: see ADR-015). The controller builds the listing from it.
 *
 * The properties accept null because a form puts null in a field left empty: it is the constraints
 * that refuse it, so the member sees a message instead of an error page.
 */
final class ListingData
{
    /** At most this many photos per listing (provisional limit: ROADMAP, open decisions). */
    public const MAX_PHOTOS = 10;

    /** Largest photo accepted, before it is shrunk. */
    public const MAX_PHOTO_SIZE = '5M';

    #[Assert\NotNull(message: 'listing.model_required')]
    public ?CarModel $carModel = null;

    // The year is chosen from a list (ListingType), which already keeps it between 1950 and next year.
    #[Assert\NotNull(message: 'listing.choice_required')]
    public ?int $year = null;

    #[Assert\NotNull(message: 'listing.choice_required')]
    public ?VehicleCondition $condition = VehicleCondition::USED;

    #[Assert\NotNull(message: 'listing.choice_required')]
    public ?BodyType $bodyType = null;

    #[Assert\NotNull(message: 'listing.choice_required')]
    public ?FuelType $fuelType = null;

    #[Assert\NotNull(message: 'listing.choice_required')]
    public ?Transmission $transmission = null;

    #[Assert\NotNull(message: 'listing.number_required')]
    #[Assert\PositiveOrZero(message: 'listing.mileage_not_negative')]
    public ?int $mileage = null;

    #[Assert\Length(max: 40)]
    public ?string $color = null;

    #[Assert\Range(min: 1, max: 6)]
    public ?int $doors = null;

    #[Assert\Range(min: 1, max: 20)]
    public ?int $seats = null;

    #[Assert\Positive]
    public ?int $horsePower = null;

    #[Assert\Range(min: 1, max: 100)]
    public ?int $fiscalHorsePower = null;

    #[Assert\Positive]
    public ?int $engineDisplacement = null;

    #[Assert\NotNull(message: 'listing.number_required')]
    #[Assert\Positive(message: 'listing.price_positive')]
    public ?int $price = null;

    #[Assert\NotBlank(message: 'listing.required')]
    #[Assert\Choice(choices: ReferenceCatalogue::GOVERNORATES)]
    public ?string $region = null;

    #[Assert\NotBlank(message: 'listing.required')]
    #[Assert\Length(max: 80)]
    public ?string $city = null;

    #[Assert\NotBlank(message: 'listing.required')]
    #[Assert\Length(min: 5, max: 160)]
    public ?string $title = null;

    #[Assert\NotBlank(message: 'listing.required')]
    #[Assert\Length(max: 5000)]
    public ?string $description = null;

    #[Assert\Length(max: 20)]
    #[Assert\Regex(pattern: '/^\+?[0-9 ]{8,20}$/', message: 'Numéro de téléphone invalide.')]
    public ?string $contactPhone = null;

    /**
     * The photos sent with the form. A draft may have none; sending the listing to the moderators needs at least one
     * (group "photos_required", chosen by ListingType when the "send" button is used). When a listing is edited, the
     * photos it already has count too: the controller adds them up (SellController::edit).
     *
     * @var list<UploadedFile>
     */
    #[Assert\Count(max: self::MAX_PHOTOS, maxMessage: 'listing_photos.too_many')]
    #[Assert\Count(min: 1, minMessage: 'listing_photos.required', groups: ['photos_required'])]
    #[Assert\All([
        new Assert\Image(
            maxSize: self::MAX_PHOTO_SIZE,
            mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
            maxPixels: 16_000_000,
        ),
    ])]
    public array $photos = [];

    /**
     * When a listing is edited: the ids of its photos that the seller ticked to remove.
     *
     * @var list<int>
     */
    public array $removePhotos = [];

    public static function from(CarListing $listing): self
    {
        $data = new self();
        $data->carModel = $listing->getCarModel();
        $data->year = $listing->getYear();
        $data->condition = $listing->getCondition();
        $data->bodyType = $listing->getBodyType();
        $data->fuelType = $listing->getFuelType();
        $data->transmission = $listing->getTransmission();
        $data->mileage = $listing->getMileage();
        $data->color = $listing->getColor();
        $data->doors = $listing->getDoors();
        $data->seats = $listing->getSeats();
        $data->horsePower = $listing->getHorsePower();
        $data->fiscalHorsePower = $listing->getFiscalHorsePower();
        $data->engineDisplacement = $listing->getEngineDisplacement();
        $data->price = $listing->getPrice();
        $data->region = $listing->getRegion();
        $data->city = $listing->getCity();
        $data->title = $listing->getTitle();
        $data->description = $listing->getDescription();
        $data->contactPhone = $listing->getContactPhone();

        return $data;
    }

    /**
     * Copies the values of the form into an existing listing (the photos are handled by the controller).
     * The form is valid, so these fields are filled in.
     */
    public function copyTo(CarListing $listing): void
    {
        $listing->setCarModel($this->carModel)
            ->setTitle((string) $this->title)
            ->setDescription((string) $this->description)
            ->setPrice((int) $this->price)
            ->setYear((int) $this->year)
            ->setMileage((int) $this->mileage)
            ->setFuelType($this->fuelType)
            ->setTransmission($this->transmission)
            ->setBodyType($this->bodyType)
            ->setCondition($this->condition)
            ->setCity((string) $this->city)
            ->setRegion($this->region)
            ->setColor($this->blankToNull($this->color))
            ->setDoors($this->doors)
            ->setSeats($this->seats)
            ->setHorsePower($this->horsePower)
            ->setFiscalHorsePower($this->fiscalHorsePower)
            ->setEngineDisplacement($this->engineDisplacement)
            ->setContactPhone($this->blankToNull($this->contactPhone));
    }

    private function blankToNull(?string $value): ?string
    {
        return '' === trim((string) $value) ? null : trim((string) $value);
    }
}
