<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une photo d'une annonce. Elle est ajoutée par CarListing::addImage() : la première photo devient la photo principale.
 */
#[ORM\Entity]
class ListingImage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'images')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?CarListing $listing = null;

    /** Le nom du fichier, choisi par le serveur (jamais celui de l'utilisateur). */
    #[ORM\Column(length: 255, unique: true)]
    private string $filename;

    #[ORM\Column(type: Types::SMALLINT, options: ['unsigned' => true, 'default' => 0])]
    private int $position = 0;

    #[ORM\Column(options: ['default' => false])]
    private bool $isMain = false;

    public function __construct(string $filename)
    {
        $this->filename = $filename;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getListing(): ?CarListing
    {
        return $this->listing;
    }

    public function setListing(?CarListing $listing): static
    {
        $this->listing = $listing;

        return $this;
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

    public function setIsMain(bool $isMain): static
    {
        $this->isMain = $isMain;

        return $this;
    }
}
