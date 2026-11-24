<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CarListing;
use App\Entity\Report;
use App\Entity\User;
use App\Enum\ReportStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Report>
 */
class ReportRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Report::class);
    }

    /**
     * Every report, the newest first, with its listing and its author loaded at once.
     *
     * @return list<Report>
     */
    public function findNewestFirst(?int $limit = null): array
    {
        $qb = $this->createQueryBuilder('r')
            ->addSelect('l', 'reporter')
            ->join('r.listing', 'l')
            ->leftJoin('r.reporter', 'reporter')
            ->orderBy('r.createdAt', 'DESC')
            ->addOrderBy('r.id', 'DESC');
        if (null !== $limit) {
            $qb->setMaxResults($limit);
        }

        return array_values($qb->getQuery()->getResult());
    }

    /**
     * Whether the member already has a report about this listing that a moderator has not closed yet.
     */
    public function hasUnclosedReport(User $reporter, CarListing $listing): bool
    {
        return null !== $this->createQueryBuilder('r')
            ->select('r.id')
            ->andWhere('r.reporter = :reporter')
            ->andWhere('r.listing = :listing')
            ->andWhere('r.status = :open OR r.status = :inReview')
            ->setParameter('reporter', $reporter)
            ->setParameter('listing', $listing)
            ->setParameter('open', ReportStatus::OPEN)
            ->setParameter('inReview', ReportStatus::IN_REVIEW)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
