<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\BodyType;
use App\Enum\FuelType;
use App\Enum\ListingStatus;
use App\Enum\SellerType;
use App\Enum\Transmission;
use App\Enum\VehicleCondition;
use App\Exception\InvalidListingStatusTransitionException;
use App\Repository\CarListingRepository;
use App\Support\Slug;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * A car for sale. Aggregate root of its images and its moderation history.
 *
 * Business rules enforced here: status transitions (with an audit trail), a single main image,
 * the seller type derived from the owner. Rules about field values (positive price, non-negative
 * mileage, valid year) are validation constraints, checked by the Validator before persisting.
 *
 * Public URL pattern (Phase 6): /annonces/{id}-{slug}. The slug is cosmetic and need not be unique.
 */
#[ORM\Entity(repositoryClass: CarListingRepository::class)]
#[ORM\Index(name: 'idx_listing_status_published', columns: ['status', 'published_at'])]
#[ORM\Index(name: 'idx_listing_status_price', columns: ['status', 'price'])]
#[ORM\HasLifecycleCallbacks]
class CarListing
{
    /** Oldest model year accepted. The newest is next year (see validateYear()). */
    public const MIN_YEAR = 1950;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    /** A listing belongs to exactly one user. Users are normally deactivated, not deleted. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $owner;

    /** RESTRICT: models are deactivated, not deleted, once listings reference them. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private CarModel $carModel;

    #[ORM\Column(length: 160)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 5, max: 160)]
    private string $title;

    #[ORM\Column(length: 190)]
    private string $slug;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 5000)]
    private string $description = '';

    /** Whole currency units (a car price has no millimes). Stored as INT. */
    #[ORM\Column(type: Types::INTEGER)]
    #[Assert\Positive(message: 'listing.price_positive')]
    private int $price;

    /** ISO 4217 code. Only TND is offered at launch; stored for the international extension. */
    #[ORM\Column(length: 3, options: ['fixed' => true, 'default' => 'TND'])]
    #[Assert\Regex(pattern: '/^[A-Z]{3}$/', message: 'listing.currency_format')]
    private string $currency = 'TND';

    #[ORM\Column(type: Types::SMALLINT)]
    private int $year;

    /** Kilometres. */
    #[ORM\Column(type: Types::INTEGER)]
    #[Assert\PositiveOrZero(message: 'listing.mileage_not_negative')]
    private int $mileage;

    #[ORM\Column(length: 20, enumType: FuelType::class)]
    private FuelType $fuelType;

    #[ORM\Column(length: 20, enumType: Transmission::class)]
    private Transmission $transmission;

    #[ORM\Column(length: 20, enumType: BodyType::class)]
    private BodyType $bodyType;

    /** Column is "vehicle_condition": CONDITION is an awkward identifier in SQL. */
    #[ORM\Column(name: 'vehicle_condition', length: 10, enumType: VehicleCondition::class)]
    private VehicleCondition $condition;

    #[ORM\Column(length: 10, enumType: SellerType::class)]
    private SellerType $sellerType;

    #[ORM\Column(length: 40, nullable: true)]
    #[Assert\Length(max: 40)]
    private ?string $color = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[Assert\Range(min: 1, max: 6)]
    private ?int $doors = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[Assert\Range(min: 1, max: 20)]
    private ?int $seats = null;

    /** Cubic centimetres. */
    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    #[Assert\Positive]
    private ?int $engineDisplacement = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[Assert\Positive]
    private ?int $horsePower = null;

    /** Chevaux fiscaux (CV), which drive the Tunisian road tax. */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[Assert\Range(min: 1, max: 100)]
    private ?int $fiscalHorsePower = null;

    /** Gouvernorat. */
    #[ORM\Column(length: 80, nullable: true)]
    private ?string $region = null;

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank]
    private string $city;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Regex(pattern: '/^\+?[0-9 ]{8,20}$/', message: 'Numéro de téléphone invalide.')]
    private ?string $contactPhone = null;

    #[ORM\Column(length: 20, enumType: ListingStatus::class)]
    private ListingStatus $status = ListingStatus::DRAFT;

    #[ORM\Column(options: ['default' => 0, 'unsigned' => true])]
    private int $viewCount = 0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $publishedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $soldAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $expiresAt = null;

    /** @var Collection<int, ListingImage> */
    #[ORM\OneToMany(targetEntity: ListingImage::class, mappedBy: 'listing', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $images;

    /** @var Collection<int, ListingModerationLog> */
    #[ORM\OneToMany(targetEntity: ListingModerationLog::class, mappedBy: 'listing', cascade: ['persist'])]
    #[ORM\OrderBy(['createdAt' => 'ASC', 'id' => 'ASC'])]
    private Collection $moderationLogs;

    public function __construct(
        User $owner,
        CarModel $carModel,
        string $title,
        int $price,
        int $year,
        int $mileage,
        FuelType $fuelType,
        Transmission $transmission,
        BodyType $bodyType,
        VehicleCondition $condition,
        string $city,
    ) {
        $this->owner = $owner;
        $this->carModel = $carModel;
        $this->price = $price;
        $this->year = $year;
        $this->mileage = $mileage;
        $this->fuelType = $fuelType;
        $this->transmission = $transmission;
        $this->bodyType = $bodyType;
        $this->condition = $condition;
        $this->city = $city;
        $this->sellerType = $owner->isDealer() ? SellerType::DEALER : SellerType::PRIVATE;
        $this->images = new ArrayCollection();
        $this->moderationLogs = new ArrayCollection();
        $this->setTitle($title);
        $this->createdAt = new \DateTimeImmutable();
    }

    // ---------------------------------------------------------------------
    // Domain behaviour
    // ---------------------------------------------------------------------

    /**
     * Moves the listing to a new status and records who did it in the moderation history.
     *
     * @throws InvalidListingStatusTransitionException when the transition is not allowed
     */
    public function changeStatus(ListingStatus $newStatus, ?User $actor = null, ?string $comment = null): void
    {
        $previous = $this->status;

        if (!$previous->canTransitionTo($newStatus)) {
            throw InvalidListingStatusTransitionException::between($previous, $newStatus);
        }

        $now = new \DateTimeImmutable();
        $this->status = $newStatus;

        // A reactivation after suspension keeps the original publication date.
        if (ListingStatus::PUBLISHED === $newStatus && ListingStatus::PENDING === $previous) {
            $this->publishedAt = $now;
        }
        if (ListingStatus::SOLD === $newStatus) {
            $this->soldAt = $now;
        }

        $this->moderationLogs->add(new ListingModerationLog($this, $previous, $newStatus, $actor, $comment));
    }

    /**
     * The first image added becomes the main image. Adding an image flagged as main demotes the others.
     */
    public function addImage(ListingImage $image): static
    {
        if ($this->images->contains($image)) {
            return $this;
        }

        $image->attachTo($this, $this->images->count());

        if ($this->images->isEmpty()) {
            $image->setIsMain(true);
        } elseif ($image->isMain()) {
            $this->demoteMainImages();
        }

        $this->images->add($image);

        return $this;
    }

    /**
     * Removes an image; if it was the main one, the next image (by position) becomes the main image.
     */
    public function removeImage(ListingImage $image): static
    {
        if (!$this->images->removeElement($image)) {
            return $this;
        }

        if ($image->isMain() && !$this->images->isEmpty()) {
            $this->setMainImage($this->images->first());
        }

        return $this;
    }

    /**
     * @throws \InvalidArgumentException when the image does not belong to this listing
     */
    public function setMainImage(ListingImage $image): static
    {
        if (!$this->images->contains($image)) {
            throw new \InvalidArgumentException('The main image must be one of the listing\'s images.');
        }

        $this->demoteMainImages();
        $image->setIsMain(true);

        return $this;
    }

    public function getMainImage(): ?ListingImage
    {
        foreach ($this->images as $image) {
            if ($image->isMain()) {
                return $image;
            }
        }

        return null;
    }

    /**
     * When the listing was last sent to the moderators: the last step into PENDING, or its creation date.
     */
    public function getSubmittedAt(): \DateTimeImmutable
    {
        $date = $this->createdAt;
        foreach ($this->moderationLogs as $log) {
            if (ListingStatus::PENDING === $log->getNewStatus()) {
                $date = $log->getCreatedAt();
            }
        }

        return $date;
    }

    /**
     * The moderator's message of the last refusal, shown to the seller while the listing is refused.
     * Null in every other status (or when the moderator wrote no message).
     */
    public function getLastRefusalComment(): ?string
    {
        if (ListingStatus::REJECTED !== $this->status) {
            return null;
        }

        $comment = null;
        foreach ($this->moderationLogs as $log) {
            if (ListingStatus::REJECTED === $log->getNewStatus()) {
                $comment = $log->getComment();
            }
        }

        return $comment;
    }

    public function incrementViewCount(): static
    {
        ++$this->viewCount;

        return $this;
    }

    public function getBrand(): Brand
    {
        return $this->carModel->getBrand();
    }

    private function demoteMainImages(): void
    {
        foreach ($this->images as $existing) {
            $existing->setIsMain(false);
        }
    }

    // ---------------------------------------------------------------------
    // Validation rules that need a little code (Symfony "Callback" constraints)
    // ---------------------------------------------------------------------

    /**
     * The model year must be between 1950 and next year (manufacturers sell next year's model early).
     */
    #[Assert\Callback]
    public function validateYear(ExecutionContextInterface $context): void
    {
        $maxYear = (int) date('Y') + 1;

        if ($this->year < self::MIN_YEAR || $this->year > $maxYear) {
            $context->buildViolation('vehicle_year.out_of_range')
                ->setTranslationDomain('validators')
                ->setParameter('{{ min }}', (string) self::MIN_YEAR)
                ->setParameter('{{ max }}', (string) $maxYear)
                ->atPath('year')
                ->addViolation();
        }
    }

    /**
     * A listing that left DRAFT needs at least one image, and when it has images exactly one of them
     * is the main one. MySQL cannot enforce "one main image" itself (no partial unique index): the
     * methods above keep it true, and this rule checks it.
     */
    #[Assert\Callback]
    public function validateImages(ExecutionContextInterface $context): void
    {
        if ($this->images->isEmpty()) {
            if (ListingStatus::DRAFT !== $this->status) {
                $context->buildViolation('listing_image.required_after_draft')
                    ->setTranslationDomain('validators')
                    ->atPath('images')
                    ->addViolation();
            }

            return;
        }

        $mainImages = 0;
        foreach ($this->images as $image) {
            if ($image->isMain()) {
                ++$mainImages;
            }
        }

        if (0 === $mainImages) {
            $context->buildViolation('listing_image.main_required')
                ->setTranslationDomain('validators')
                ->atPath('images')
                ->addViolation();
        } elseif ($mainImages > 1) {
            $context->buildViolation('listing_image.main_unique')
                ->setTranslationDomain('validators')
                ->atPath('images')
                ->addViolation();
        }
    }

    // ---------------------------------------------------------------------
    // Accessors
    // ---------------------------------------------------------------------

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Doctrine calls this before every UPDATE (the class has #[ORM\HasLifecycleCallbacks]).
     */
    #[ORM\PreUpdate]
    public function refreshUpdatedAt(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function getCarModel(): CarModel
    {
        return $this->carModel;
    }

    public function setCarModel(CarModel $carModel): static
    {
        $this->carModel = $carModel;

        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;
        $this->slug = Slug::from($title);

        return $this;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getPrice(): int
    {
        return $this->price;
    }

    public function setPrice(int $price): static
    {
        $this->price = $price;

        return $this;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): static
    {
        $this->currency = $currency;

        return $this;
    }

    public function getYear(): int
    {
        return $this->year;
    }

    public function setYear(int $year): static
    {
        $this->year = $year;

        return $this;
    }

    public function getMileage(): int
    {
        return $this->mileage;
    }

    public function setMileage(int $mileage): static
    {
        $this->mileage = $mileage;

        return $this;
    }

    public function getFuelType(): FuelType
    {
        return $this->fuelType;
    }

    public function setFuelType(FuelType $fuelType): static
    {
        $this->fuelType = $fuelType;

        return $this;
    }

    public function getTransmission(): Transmission
    {
        return $this->transmission;
    }

    public function setTransmission(Transmission $transmission): static
    {
        $this->transmission = $transmission;

        return $this;
    }

    public function getBodyType(): BodyType
    {
        return $this->bodyType;
    }

    public function setBodyType(BodyType $bodyType): static
    {
        $this->bodyType = $bodyType;

        return $this;
    }

    public function getCondition(): VehicleCondition
    {
        return $this->condition;
    }

    public function setCondition(VehicleCondition $condition): static
    {
        $this->condition = $condition;

        return $this;
    }

    public function getSellerType(): SellerType
    {
        return $this->sellerType;
    }

    public function getColor(): ?string
    {
        return $this->color;
    }

    public function setColor(?string $color): static
    {
        $this->color = $color;

        return $this;
    }

    public function getDoors(): ?int
    {
        return $this->doors;
    }

    public function setDoors(?int $doors): static
    {
        $this->doors = $doors;

        return $this;
    }

    public function getSeats(): ?int
    {
        return $this->seats;
    }

    public function setSeats(?int $seats): static
    {
        $this->seats = $seats;

        return $this;
    }

    public function getEngineDisplacement(): ?int
    {
        return $this->engineDisplacement;
    }

    public function setEngineDisplacement(?int $engineDisplacement): static
    {
        $this->engineDisplacement = $engineDisplacement;

        return $this;
    }

    public function getHorsePower(): ?int
    {
        return $this->horsePower;
    }

    public function setHorsePower(?int $horsePower): static
    {
        $this->horsePower = $horsePower;

        return $this;
    }

    public function getFiscalHorsePower(): ?int
    {
        return $this->fiscalHorsePower;
    }

    public function setFiscalHorsePower(?int $fiscalHorsePower): static
    {
        $this->fiscalHorsePower = $fiscalHorsePower;

        return $this;
    }

    public function getRegion(): ?string
    {
        return $this->region;
    }

    public function setRegion(?string $region): static
    {
        $this->region = $region;

        return $this;
    }

    public function getCity(): string
    {
        return $this->city;
    }

    public function setCity(string $city): static
    {
        $this->city = $city;

        return $this;
    }

    public function getContactPhone(): ?string
    {
        return $this->contactPhone;
    }

    public function setContactPhone(?string $contactPhone): static
    {
        $this->contactPhone = $contactPhone;

        return $this;
    }

    public function getStatus(): ListingStatus
    {
        return $this->status;
    }

    public function getViewCount(): int
    {
        return $this->viewCount;
    }

    public function getPublishedAt(): ?\DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function getSoldAt(): ?\DateTimeImmutable
    {
        return $this->soldAt;
    }

    public function getExpiresAt(): ?\DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function setExpiresAt(?\DateTimeImmutable $expiresAt): static
    {
        $this->expiresAt = $expiresAt;

        return $this;
    }

    /**
     * @return Collection<int, ListingImage>
     */
    public function getImages(): Collection
    {
        return $this->images;
    }

    /**
     * @return Collection<int, ListingModerationLog>
     */
    public function getModerationLogs(): Collection
    {
        return $this->moderationLogs;
    }
}
