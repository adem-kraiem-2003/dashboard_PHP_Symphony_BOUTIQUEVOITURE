<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CarListing;
use App\Entity\Conversation;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Conversation>
 */
class ConversationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Conversation::class);
    }

    /**
     * The conversations a member takes part in, as buyer or as seller, the most recent first.
     *
     * @return list<Conversation>
     */
    public function findOfMember(User $member): array
    {
        return array_values($this->createQueryBuilder('c')
            ->addSelect('l', 'buyer', 'seller')
            ->leftJoin('c.listing', 'l')
            ->join('c.buyer', 'buyer')
            ->join('c.seller', 'seller')
            ->andWhere('c.buyer = :member OR c.seller = :member')
            ->setParameter('member', $member)
            ->orderBy('c.lastMessageAt', 'DESC')
            ->addOrderBy('c.id', 'DESC')
            ->getQuery()
            ->getResult());
    }

    /**
     * The conversation a buyer already has about a listing (there is one at most: the table says so).
     */
    public function findOneAbout(CarListing $listing, User $buyer): ?Conversation
    {
        return $this->findOneBy(['listing' => $listing, 'buyer' => $buyer]);
    }

    /**
     * In how many conversations the other person wrote something the member has not read yet.
     */
    public function countUnreadFor(User $member): int
    {
        return (int) $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->andWhere('(c.buyer = :member AND (c.buyerLastReadAt IS NULL OR c.lastMessageAt > c.buyerLastReadAt))
                OR (c.seller = :member AND (c.sellerLastReadAt IS NULL OR c.lastMessageAt > c.sellerLastReadAt))')
            ->setParameter('member', $member)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
