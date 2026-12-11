<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CarListingRepository;
use App\Support\Slug;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Une voiture administrée dans le back-office.
 */
#[ORM\Entity(repositoryClass: CarListingRepository::class)]
class CarListing
{
    /** L'année de modèle la plus ancienne acceptée. */
    public const MIN_YEAR = 1950;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $owner = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull(message: 'Choisissez le modèle du véhicule.')]
    private ?CarModel $carModel = null;

    #[ORM\Column(length: 160)]
    #[Assert\NotBlank(message: 'Donnez un titre à votre annonce.')]
    #[Assert\Length(min: 5, max: 160, minMessage: 'Le titre doit faire au moins {{ limit }} caractères.', maxMessage: 'Le titre ne peut pas dépasser {{ limit }} caractères.')]
    private ?string $title = null;

    #[ORM\Column(length: 190)]
    private string $slug = '';

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'Décrivez votre véhicule.')]
    #[Assert\Length(max: 5000, maxMessage: 'La description ne peut pas dépasser {{ limit }} caractères.')]
    private ?string $description = null;

    /** Le prix en dinars tunisiens (TND), sans millimes. */
    #[ORM\Column(type: Types::INTEGER)]
    #[Assert\NotNull(message: 'Indiquez le prix.')]
    #[Assert\Positive(message: 'Le prix doit être supérieur à zéro.')]
    private ?int $price = null;

    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\NotNull(message: "Choisissez l'année.")]
    #[Assert\Range(min: self::MIN_YEAR, max: 2100, notInRangeMessage: "Cette année n'est pas possible.")]
    private ?int $year = null;

    /** Le kilométrage. */
    #[ORM\Column(type: Types::INTEGER)]
    #[Assert\NotNull(message: 'Indiquez le kilométrage.')]
    #[Assert\PositiveOrZero(message: 'Le kilométrage ne peut pas être négatif.')]
    private ?int $mileage = null;

    #[ORM\Column(length: 20)]
    #[Assert\NotNull(message: 'Faites un choix dans la liste.')]
    private ?string $fuelType = null;

    #[ORM\Column(length: 20)]
    #[Assert\NotNull(message: 'Faites un choix dans la liste.')]
    private ?string $transmission = null;

    #[ORM\Column(length: 20)]
    #[Assert\NotNull(message: 'Faites un choix dans la liste.')]
    private ?string $bodyType = null;

    /** La colonne s'appelle "vehicle_condition" : CONDITION est un mot gênant en SQL. */
    #[ORM\Column(name: 'vehicle_condition', length: 10)]
    #[Assert\NotNull(message: 'Faites un choix dans la liste.')]
    private ?string $condition = null;

    #[ORM\Column(length: 40, nullable: true)]
    #[Assert\Length(max: 40)]
    private ?string $color = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[Assert\Range(min: 1, max: 6, notInRangeMessage: 'Entre 1 et 6 portes.')]
    private ?int $doors = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[Assert\Range(min: 1, max: 20, notInRangeMessage: 'Entre 1 et 20 places.')]
    private ?int $seats = null;

    /** La cylindrée en cm3. */
    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    #[Assert\Positive]
    private ?int $engineDisplacement = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[Assert\Positive]
    private ?int $horsePower = null;

    /** Les chevaux fiscaux (CV). */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[Assert\Range(min: 1, max: 100, notInRangeMessage: 'Entre 1 et 100 CV.')]
    private ?int $fiscalHorsePower = null;

    /** Le gouvernorat. */
    #[ORM\Column(length: 80, nullable: true)]
    #[Assert\NotBlank(message: 'Choisissez la région.')]
    private ?string $region = null;

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank(message: 'Indiquez la ville.')]
    #[Assert\Length(max: 80)]
    private ?string $city = null;

    #[ORM\Column(length: 20)]
    #[Assert\NotBlank(message: 'Indiquez le numéro de téléphone.')]
    #[Assert\Regex(pattern: '/^\+?[0-9 ]{8,20}$/', message: 'Numéro de téléphone invalide.')]
    private ?string $contactPhone = null;

    #[ORM\Column(length: 20)]
    private string $status = 'published';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $refusalComment = null;

    #[ORM\Column(options: ['default' => 0, 'unsigned' => true])]
    private int $viewCount = 0;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $publishedAt = null;

    /** @var Collection<int, ListingImage> */
    #[ORM\OneToMany(targetEntity: ListingImage::class, mappedBy: 'listing', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $images;

    public function __construct()
    {
        $this->images = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

    /**
     * La première photo ajoutée devient la photo principale.
     */
    public function addImage(ListingImage $image): static
    {
        if (!$this->images->contains($image)) {
            $image->setListing($this);
            $image->setPosition($this->images->count());
            $image->setIsMain($this->images->isEmpty());
            $this->images->add($image);
        }

        return $this;
    }

    /**
     * Retire une photo ; si c'était la principale, la suivante le devient.
     */
    public function removeImage(ListingImage $image): static
    {
        $this->images->removeElement($image);

        if ($image->isMain() && !$this->images->isEmpty()) {
            $this->images->first()->setIsMain(true);
        }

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

    public function incrementViewCount(): static
    {
        ++$this->viewCount;

        return $this;
    }

    public function getBrand(): Brand
    {
        return $this->carModel->getBrand();
    }

    // ---------------------------------------------------------------------
    // Accesseurs
    // ---------------------------------------------------------------------

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOwner(): ?User
    {
        return $this->owner;
    }

    public function setOwner(?User $owner): static
    {
        $this->owner = $owner;

        return $this;
    }

    public function getCarModel(): ?CarModel
    {
        return $this->carModel;
    }

    public function setCarModel(?CarModel $carModel): static
    {
        $this->carModel = $carModel;

        return $this;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(?string $title): static
    {
        $this->title = $title;
        $this->slug = Slug::from((string) $title);

        return $this;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getPrice(): ?int
    {
        return $this->price;
    }

    public function setPrice(?int $price): static
    {
        $this->price = $price;

        return $this;
    }

    public function getYear(): ?int
    {
        return $this->year;
    }

    public function setYear(?int $year): static
    {
        $this->year = $year;

        return $this;
    }

    public function getMileage(): ?int
    {
        return $this->mileage;
    }

    public function setMileage(?int $mileage): static
    {
        $this->mileage = $mileage;

        return $this;
    }

    public function getFuelType(): ?string
    {
        return $this->fuelType;
    }

    public function setFuelType(?string $fuelType): static
    {
        $this->fuelType = $fuelType;

        return $this;
    }

    public function getTransmission(): ?string
    {
        return $this->transmission;
    }

    public function setTransmission(?string $transmission): static
    {
        $this->transmission = $transmission;

        return $this;
    }

    public function getBodyType(): ?string
    {
        return $this->bodyType;
    }

    public function setBodyType(?string $bodyType): static
    {
        $this->bodyType = $bodyType;

        return $this;
    }

    public function getCondition(): ?string
    {
        return $this->condition;
    }

    public function setCondition(?string $condition): static
    {
        $this->condition = $condition;

        return $this;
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

    public function getCity(): ?string
    {
        return $this->city;
    }

    public function setCity(?string $city): static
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

    public function getStatus(): string
    {
        return $this->status;
    }

    /**
     * Change le statut. La date de publication est notée la première fois que l'annonce est publiée.
     */
    public function setStatus(string $status): static
    {
        $this->status = $status;

        if ('published' === $status && null === $this->publishedAt) {
            $this->publishedAt = new \DateTimeImmutable();
        }

        return $this;
    }

    public function getRefusalComment(): ?string
    {
        return $this->refusalComment;
    }

    public function setRefusalComment(?string $refusalComment): static
    {
        $this->refusalComment = $refusalComment;

        return $this;
    }

    public function getViewCount(): int
    {
        return $this->viewCount;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getPublishedAt(): ?\DateTimeImmutable
    {
        return $this->publishedAt;
    }

    /**
     * @return Collection<int, ListingImage>
     */
    public function getImages(): Collection
    {
        return $this->images;
    }
}
