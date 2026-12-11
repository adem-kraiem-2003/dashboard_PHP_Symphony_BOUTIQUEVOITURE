<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CarListing;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CarListing>
 */
class CarListingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CarListing::class);
    }

    /**
     * Recherche les voitures par titre, marque, modèle ou ville, puis ne charge que la page demandée.
     *
     * @return Paginator<CarListing>
     */
    public function searchForAdmin(string $search, int $page, int $perPage): Paginator
    {
        $queryBuilder = $this->createQueryBuilder('l')
            ->addSelect('m', 'b')
            ->join('l.carModel', 'm')
            ->join('m.brand', 'b')
            ->orderBy('l.createdAt', 'DESC')
            ->addOrderBy('l.id', 'DESC');

        if ('' !== $search) {
            $queryBuilder
                ->andWhere('(l.title LIKE :search OR m.name LIKE :search OR b.name LIKE :search OR l.city LIKE :search)')
                ->setParameter('search', '%'.$search.'%');
        }

        $queryBuilder
            ->setFirstResult((max(1, $page) - 1) * max(1, $perPage))
            ->setMaxResults(max(1, $perPage));

        return new Paginator($queryBuilder->getQuery(), false);
    }
}
