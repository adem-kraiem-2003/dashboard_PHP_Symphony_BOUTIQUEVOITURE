<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\BrandRepository;
use App\Support\Slug;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: BrandRepository::class)]
#[UniqueEntity(fields: ['name'])]
#[UniqueEntity(fields: ['slug'])]
class Brand
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 80, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 80)]
    private string $name;

    #[ORM\Column(length: 100, unique: true)]
    private string $slug;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $logoFilename = null;

    /** Deactivate instead of deleting: listings keep pointing at the brand's models. */
    #[ORM\Column(options: ['default' => true])]
    private bool $isActive = true;

    /** @var Collection<int, CarModel> */
    #[ORM\OneToMany(targetEntity: CarModel::class, mappedBy: 'brand')]
    #[ORM\OrderBy(['name' => 'ASC'])]
    private Collection $models;

    public function __construct(string $name)
    {
        $this->models = new ArrayCollection();
        $this->setName($name);
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getLogoFilename(): ?string
    {
        return $this->logoFilename;
    }

    public function setLogoFilename(?string $logoFilename): static
    {
        $this->logoFilename = $logoFilename;

        return $this;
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
     * @return Collection<int, CarModel>
     */
    public function getModels(): Collection
    {
        return $this->models;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
