<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CarListing;
use App\Entity\Favorite;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Favorite>
 */
class FavoriteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Favorite::class);
    }

    public function findOneOf(User $user, CarListing $listing): ?Favorite
    {
        return $this->findOneBy(['user' => $user, 'listing' => $listing]);
    }

    /**
     * The ids of every listing the member put in their favourites (to draw the hearts of a page with one query).
     *
     * @return list<int>
     */
    public function listingIdsOf(User $user): array
    {
        $rows = $this->createQueryBuilder('f')
            ->select('IDENTITY(f.listing) AS listingId')
            ->andWhere('f.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getScalarResult();

        return array_map(static fn (array $row): int => (int) $row['listingId'], $rows);
    }
}
