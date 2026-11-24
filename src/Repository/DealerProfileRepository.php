<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\DealerProfile;
use App\Support\Slug;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DealerProfile>
 */
class DealerProfileRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DealerProfile::class);
    }

    /**
     * The dealers of the public directory, by name: optionally with a word in the company name, optionally of one city.
     * The dealers whose account is disabled are not listed.
     *
     * @return list<DealerProfile>
     */
    public function findForDirectory(string $name, string $city): array
    {
        $qb = $this->createQueryBuilder('d')
            ->addSelect('o')
            ->join('d.owner', 'o')
            ->andWhere('o.isActive = true')
            ->orderBy('d.companyName', 'ASC');
        if ('' !== $name) {
            $qb->andWhere('d.companyName LIKE :name')->setParameter('name', '%'.addcslashes($name, '%_').'%');
        }
        if ('' !== $city) {
            $qb->andWhere('d.city = :city')->setParameter('city', $city);
        }

        return array_values($qb->getQuery()->getResult());
    }

    /**
     * The cities where there is a dealer (the choices of the directory filter), alphabetical.
     *
     * @return list<string>
     */
    public function findCities(): array
    {
        $rows = $this->createQueryBuilder('d')
            ->select('DISTINCT d.city AS city')
            ->join('d.owner', 'o')
            ->andWhere('o.isActive = true')
            ->orderBy('d.city', 'ASC')
            ->getQuery()
            ->getScalarResult();

        return array_map(static fn (array $row): string => (string) $row['city'], $rows);
    }

    /**
     * A dealer page: the profile of an active account, or null.
     */
    public function findOnePublicBySlug(string $slug): ?DealerProfile
    {
        return $this->createQueryBuilder('d')
            ->addSelect('o')
            ->join('d.owner', 'o')
            ->andWhere('d.slug = :slug')
            ->andWhere('o.isActive = true')
            ->setParameter('slug', $slug)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * A web address for a company name that nobody uses yet: "garage-el-amen", then "garage-el-amen-2", "-3"...
     * (two companies can have the same name; their pages cannot have the same address).
     */
    public function uniqueSlugFor(string $companyName, ?DealerProfile $except = null): string
    {
        $base = Slug::from($companyName);
        $base = '' === $base ? 'concessionnaire' : $base;

        $slug = $base;
        for ($number = 2; ; ++$number) {
            $existing = $this->findOneBy(['slug' => $slug]);
            if (null === $existing || (null !== $except && $existing->getId() === $except->getId())) {
                return $slug;
            }
            $slug = $base.'-'.$number;
        }
    }
}
