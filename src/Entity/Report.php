<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ReportReason;
use App\Enum\ReportStatus;
use App\Exception\InvalidReportStatusTransitionException;
use App\Repository\ReportRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A user's complaint about a listing, handled by a moderator.
 * The reporter and the handler are SET NULL on user deletion so the moderation record survives.
 */
#[ORM\Entity(repositoryClass: ReportRepository::class)]
#[ORM\Index(name: 'idx_report_status_created', columns: ['status', 'created_at'])]
class Report
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private CarListing $listing;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $reporter;

    #[ORM\Column(length: 30, enumType: ReportReason::class)]
    private ReportReason $reason;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 2000)]
    private ?string $details = null;

    #[ORM\Column(length: 20, enumType: ReportStatus::class)]
    private ReportStatus $status = ReportStatus::OPEN;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $handledBy = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $handledAt = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 2000)]
    private ?string $resolutionNote = null;

    /** The longest note a moderator can write when closing a report (the validation of the field allows 2000). */
    public const MAX_NOTE_LENGTH = 1000;

    public function __construct(CarListing $listing, ?User $reporter, ReportReason $reason, ?string $details = null)
    {
        $this->listing = $listing;
        $this->reporter = $reporter;
        $this->reason = $reason;
        $this->details = $details;
        $this->createdAt = new \DateTimeImmutable();
    }

    /**
     * A moderator moves the report forward: taken in charge, then resolved or dismissed.
     * Records who did it and when.
     *
     * @throws InvalidReportStatusTransitionException when the transition is not allowed
     */
    public function changeStatus(ReportStatus $newStatus, User $handler, ?string $note = null): void
    {
        if (!$this->status->canTransitionTo($newStatus)) {
            throw InvalidReportStatusTransitionException::between($this->status, $newStatus);
        }

        $this->status = $newStatus;
        $this->handledBy = $handler;
        $this->handledAt = new \DateTimeImmutable();
        if (null !== $note) {
            $this->resolutionNote = $note;
        }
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

    public function getReporter(): ?User
    {
        return $this->reporter;
    }

    public function getReason(): ReportReason
    {
        return $this->reason;
    }

    public function getDetails(): ?string
    {
        return $this->details;
    }

    public function getStatus(): ReportStatus
    {
        return $this->status;
    }

    public function setStatus(ReportStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getHandledBy(): ?User
    {
        return $this->handledBy;
    }

    public function setHandledBy(?User $handledBy): static
    {
        $this->handledBy = $handledBy;

        return $this;
    }

    public function getHandledAt(): ?\DateTimeImmutable
    {
        return $this->handledAt;
    }

    public function setHandledAt(?\DateTimeImmutable $handledAt): static
    {
        $this->handledAt = $handledAt;

        return $this;
    }

    public function getResolutionNote(): ?string
    {
        return $this->resolutionNote;
    }

    public function setResolutionNote(?string $resolutionNote): static
    {
        $this->resolutionNote = $resolutionNote;

        return $this;
    }
}
