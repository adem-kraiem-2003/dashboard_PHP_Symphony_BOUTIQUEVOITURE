<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Brand;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Brand>
 */
class BrandRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Brand::class);
    }

    /**
     * Every brand with every model, active or not, for the back office.
     *
     * @return list<Brand>
     */
    public function findAllWithModels(): array
    {
        return array_values($this->createQueryBuilder('b')
            ->addSelect('m')
            ->leftJoin('b.models', 'm')
            ->orderBy('b.name', 'ASC')
            ->addOrderBy('m.name', 'ASC')
            ->getQuery()
            ->getResult());
    }

    /**
     * Active brands, each with its active models only, for the search forms.
     *
     * @return list<Brand>
     */
    public function findActiveWithModels(): array
    {
        return $this->createQueryBuilder('b')
            ->addSelect('m')
            ->leftJoin('b.models', 'm', 'WITH', 'm.isActive = true')
            ->andWhere('b.isActive = true')
            ->orderBy('b.name', 'ASC')
            ->addOrderBy('m.name', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
