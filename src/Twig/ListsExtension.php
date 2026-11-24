<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\User;
use App\Repository\ConversationRepository;
use App\Repository\FavoriteRepository;
use App\Service\CompareList;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * What the pages need to know about the visitor: which listings are in their favourites (favorite_ids()) and in
 * their comparison (compare_ids()), and how many conversations have something unread (unread_messages()).
 * One query per page, not one per card.
 */
final class ListsExtension extends AbstractExtension implements ResetInterface
{
    /** @var list<int>|null */
    private ?array $favoriteIds = null;

    private ?int $unreadMessages = null;

    public function __construct(
        private readonly Security $security,
        private readonly FavoriteRepository $favorites,
        private readonly ConversationRepository $conversations,
        private readonly CompareList $compareList,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('favorite_ids', $this->favoriteIds(...)),
            new TwigFunction('compare_ids', $this->compareList->ids(...)),
            new TwigFunction('unread_messages', $this->unreadMessages(...)),
        ];
    }

    /**
     * @return list<int>
     */
    public function favoriteIds(): array
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return [];
        }

        return $this->favoriteIds ??= $this->favorites->listingIdsOf($user);
    }

    public function unreadMessages(): int
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return 0;
        }

        return $this->unreadMessages ??= $this->conversations->countUnreadFor($user);
    }

    /**
     * Called by Symfony between two requests when one process serves several (tests, workers).
     */
    public function reset(): void
    {
        $this->favoriteIds = null;
        $this->unreadMessages = null;
    }
}
