<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CarListing;
use App\Entity\CarOrder;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CarOrder>
 */
class CarOrderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CarOrder::class);
    }

    /**
     * @return list<CarOrder>
     */
    public function findAllForAdmin(): array
    {
        return $this->createQueryBuilder('o')
            ->addSelect('l', 'm', 'b', 'u')
            ->join('o.listing', 'l')
            ->join('l.carModel', 'm')
            ->join('m.brand', 'b')
            ->join('o.buyer', 'u')
            ->orderBy('o.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<CarOrder>
     */
    public function findForBuyer(User $buyer): array
    {
        return $this->createQueryBuilder('o')
            ->addSelect('l', 'm', 'b')
            ->join('o.listing', 'l')
            ->join('l.carModel', 'm')
            ->join('m.brand', 'b')
            ->andWhere('o.buyer = :buyer')
            ->setParameter('buyer', $buyer)
            ->orderBy('o.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findOneForAdmin(int $id): ?CarOrder
    {
        return $this->createQueryBuilder('o')
            ->addSelect('l', 'm', 'b', 'u')
            ->join('o.listing', 'l')
            ->join('l.carModel', 'm')
            ->join('m.brand', 'b')
            ->join('o.buyer', 'u')
            ->andWhere('o.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findListingId(int $orderId): ?int
    {
        $result = $this->createQueryBuilder('o')
            ->select('IDENTITY(o.listing) AS listingId')
            ->andWhere('o.id = :id')
            ->setParameter('id', $orderId)
            ->getQuery()
            ->getOneOrNullResult();

        return null === $result ? null : (int) $result['listingId'];
    }

    public function hasAcceptedForListing(CarListing $listing): bool
    {
        return null !== $this->findOneBy(['listing' => $listing, 'status' => 'accepted']);
    }
}
