<?php

declare(strict_types=1);

namespace App\Entity;

use App\Exception\NotAConversationParticipantException;
use App\Exception\SelfMessagingNotAllowedException;
use App\Repository\ConversationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A private thread between one buyer and the seller of one listing. Only these two users may read
 * or write in it; isParticipant() is the single source of truth for the future ConversationVoter.
 *
 * The listing is kept as SET NULL on delete so the history survives the removal of an ad.
 */
#[ORM\Entity(repositoryClass: ConversationRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_conversation_listing_buyer', columns: ['listing_id', 'buyer_id'])]
#[ORM\Index(name: 'idx_conversation_buyer_last', columns: ['buyer_id', 'last_message_at'])]
#[ORM\Index(name: 'idx_conversation_seller_last', columns: ['seller_id', 'last_message_at'])]
class Conversation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?CarListing $listing;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $buyer;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $seller;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $lastMessageAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $buyerLastReadAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $sellerLastReadAt = null;

    /** @var Collection<int, Message> */
    #[ORM\OneToMany(targetEntity: Message::class, mappedBy: 'conversation', cascade: ['persist'])]
    #[ORM\OrderBy(['createdAt' => 'ASC', 'id' => 'ASC'])]
    private Collection $messages;

    /**
     * @throws SelfMessagingNotAllowedException when the buyer owns the listing
     */
    public function __construct(CarListing $listing, User $buyer)
    {
        $seller = $listing->getOwner();

        if ($buyer->isSameAs($seller)) {
            throw new SelfMessagingNotAllowedException();
        }

        $this->listing = $listing;
        $this->buyer = $buyer;
        $this->seller = $seller;
        $this->messages = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
        $this->lastMessageAt = $this->getCreatedAt();
    }

    /**
     * @throws NotAConversationParticipantException when the sender is neither the buyer nor the seller
     */
    public function addMessage(User $sender, string $content): Message
    {
        if (!$this->isParticipant($sender)) {
            throw new NotAConversationParticipantException();
        }

        $message = new Message($this, $sender, $content);
        $this->messages->add($message);
        $this->lastMessageAt = $message->getCreatedAt();

        // Writing implies having read everything so far.
        $this->markReadBy($sender, $message->getCreatedAt());

        return $message;
    }

    public function isParticipant(User $user): bool
    {
        return $user->isSameAs($this->buyer) || $user->isSameAs($this->seller);
    }

    /**
     * @throws NotAConversationParticipantException
     */
    public function markReadBy(User $reader, ?\DateTimeImmutable $at = null): void
    {
        $at ??= new \DateTimeImmutable();

        if ($reader->isSameAs($this->buyer)) {
            $this->buyerLastReadAt = $at;
        } elseif ($reader->isSameAs($this->seller)) {
            $this->sellerLastReadAt = $at;
        } else {
            throw new NotAConversationParticipantException();
        }
    }

    /**
     * Whether something was written that this participant has not read yet (a conversation never opened counts).
     * A person who is not in the conversation has nothing unread.
     */
    public function isUnreadFor(User $user): bool
    {
        if ($user->isSameAs($this->buyer)) {
            $readAt = $this->buyerLastReadAt;
        } elseif ($user->isSameAs($this->seller)) {
            $readAt = $this->sellerLastReadAt;
        } else {
            return false;
        }

        return null === $readAt || $this->lastMessageAt > $readAt;
    }

    public function getOtherParticipant(User $user): User
    {
        if ($user->isSameAs($this->buyer)) {
            return $this->seller;
        }
        if ($user->isSameAs($this->seller)) {
            return $this->buyer;
        }

        throw new NotAConversationParticipantException();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getListing(): ?CarListing
    {
        return $this->listing;
    }

    public function getBuyer(): User
    {
        return $this->buyer;
    }

    public function getSeller(): User
    {
        return $this->seller;
    }

    public function getLastMessageAt(): \DateTimeImmutable
    {
        return $this->lastMessageAt;
    }

    public function getBuyerLastReadAt(): ?\DateTimeImmutable
    {
        return $this->buyerLastReadAt;
    }

    public function getSellerLastReadAt(): ?\DateTimeImmutable
    {
        return $this->sellerLastReadAt;
    }

    /**
     * @return Collection<int, Message>
     */
    public function getMessages(): Collection
    {
        return $this->messages;
    }
}
