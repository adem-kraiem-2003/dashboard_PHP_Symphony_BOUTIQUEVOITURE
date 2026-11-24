<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CarModelRepository;
use App\Support\Slug;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CarModelRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_car_model_brand_slug', columns: ['brand_id', 'slug'])]
#[UniqueEntity(fields: ['brand', 'slug'])]
class CarModel
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** RESTRICT: a brand that still has models cannot be deleted, only deactivated. */
    #[ORM\ManyToOne(inversedBy: 'models')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Brand $brand;

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 80)]
    private string $name;

    #[ORM\Column(length: 100)]
    private string $slug;

    #[ORM\Column(options: ['default' => true])]
    private bool $isActive = true;

    public function __construct(Brand $brand, string $name)
    {
        $this->brand = $brand;
        $this->setName($name);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBrand(): Brand
    {
        return $this->brand;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;
        $this->slug = Slug::from($name);

        return $this;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;

        return $this;
    }

    /**
     * "Peugeot 208", as displayed in listings.
     */
    public function getFullName(): string
    {
        return $this->brand->getName().' '.$this->name;
    }

    public function __toString(): string
    {
        return $this->getFullName();
    }
}
