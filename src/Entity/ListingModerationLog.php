<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ListingStatus;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Append-only audit trail of a listing's status changes (the "moderation history" business rule).
 * Written by CarListing::changeStatus(); never edited afterwards.
 */
#[ORM\Entity]
#[ORM\Index(name: 'idx_moderation_log_listing', columns: ['listing_id', 'created_at'])]
class ListingModerationLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne(inversedBy: 'moderationLogs')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private CarListing $listing;

    #[ORM\Column(length: 20, enumType: ListingStatus::class)]
    private ListingStatus $previousStatus;

    #[ORM\Column(length: 20, enumType: ListingStatus::class)]
    private ListingStatus $newStatus;

    /** Null for automatic changes (e.g. expiry) and when the acting user is later deleted. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $actor;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $comment;

    public function __construct(
        CarListing $listing,
        ListingStatus $previousStatus,
        ListingStatus $newStatus,
        ?User $actor = null,
        ?string $comment = null,
    ) {
        $this->listing = $listing;
        $this->previousStatus = $previousStatus;
        $this->newStatus = $newStatus;
        $this->actor = $actor;
        $this->comment = $comment;
        $this->createdAt = new \DateTimeImmutable();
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

    public function getPreviousStatus(): ListingStatus
    {
        return $this->previousStatus;
    }

    public function getNewStatus(): ListingStatus
    {
        return $this->newStatus;
    }

    public function getActor(): ?User
    {
        return $this->actor;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }
}
