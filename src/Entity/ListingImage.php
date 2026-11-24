<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A stored image file of a listing. Created and organised through CarListing::addImage(),
 * which guarantees that exactly one image of a listing is the main one.
 */
#[ORM\Entity]
#[ORM\Index(name: 'idx_listing_image_position', columns: ['listing_id', 'position'])]
class ListingImage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne(inversedBy: 'images')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private CarListing $listing;

    /** Server-generated file name (never the client's); unique, so two images can never share a file. */
    #[ORM\Column(length: 255, unique: true)]
    private string $filename;

    #[ORM\Column(type: Types::SMALLINT, options: ['unsigned' => true, 'default' => 0])]
    private int $position = 0;

    #[ORM\Column(options: ['default' => false])]
    private bool $isMain = false;

    public function __construct(string $filename, bool $isMain = false)
    {
        $this->filename = $filename;
        $this->isMain = $isMain;
        $this->createdAt = new \DateTimeImmutable();
    }

    /**
     * Called by CarListing::addImage() only.
     *
     * @internal
     */
    public function attachTo(CarListing $listing, int $position): void
    {
        $this->listing = $listing;
        $this->position = $position;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getListing(): CarListing
    {
        return $this->listing;
    }

    public function getFilename(): string
    {
        return $this->filename;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function isMain(): bool
    {
        return $this->isMain;
    }

    /**
     * Prefer CarListing::setMainImage(), which also demotes the previous main image.
     */
    public function setIsMain(bool $isMain): static
    {
        $this->isMain = $isMain;

        return $this;
    }
}
