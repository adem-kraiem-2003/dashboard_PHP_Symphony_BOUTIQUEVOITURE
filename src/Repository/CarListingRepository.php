<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CarListing;
use App\Entity\Favorite;
use App\Entity\User;
use App\Enum\ListingStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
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
     * The newest published listings (homepage).
     *
     * @return list<CarListing>
     */
    public function findLatestPublished(int $limit): array
    {
        $query = $this->publishedQuery()
            ->orderBy('l.publishedAt', 'DESC')
            ->addOrderBy('l.id', 'DESC')
            ->setFirstResult(0)
            ->setMaxResults($limit)
            ->getQuery();

        return array_values(iterator_to_array(new Paginator($query, true)));
    }

    /**
     * Catalogue search over published listings.
     *
     * $filters may contain: brand (slug), model (id), maxPrice, bodyType, fuelType, transmission,
     * sellerType, condition (enums). Unknown keys are ignored. $sort is one of "recent" (default), "price_asc",
     * "price_desc", "mileage_asc", "year_desc".
     *
     * @param array<string, mixed> $filters
     *
     * @return Paginator<CarListing>
     */
    public function search(array $filters, string $sort, int $page, int $perPage): Paginator
    {
        $qb = $this->publishedQuery();

        if (isset($filters['brand'])) {
            $qb->andWhere('b.slug = :brand')->setParameter('brand', $filters['brand']);
        }
        if (isset($filters['model'])) {
            $qb->andWhere('m.id = :model')->setParameter('model', $filters['model']);
        }
        if (isset($filters['maxPrice'])) {
            $qb->andWhere('l.price <= :maxPrice')->setParameter('maxPrice', $filters['maxPrice']);
        }
        if (isset($filters['bodyType'])) {
            $qb->andWhere('l.bodyType = :bodyType')->setParameter('bodyType', $filters['bodyType']);
        }
        if (isset($filters['fuelType'])) {
            $qb->andWhere('l.fuelType = :fuelType')->setParameter('fuelType', $filters['fuelType']);
        }
        if (isset($filters['transmission'])) {
            $qb->andWhere('l.transmission = :transmission')->setParameter('transmission', $filters['transmission']);
        }
        if (isset($filters['sellerType'])) {
            $qb->andWhere('l.sellerType = :sellerType')->setParameter('sellerType', $filters['sellerType']);
        }
        if (isset($filters['condition'])) {
            $qb->andWhere('l.condition = :condition')->setParameter('condition', $filters['condition']);
        }

        match ($sort) {
            'price_asc' => $qb->orderBy('l.price', 'ASC'),
            'price_desc' => $qb->orderBy('l.price', 'DESC'),
            'mileage_asc' => $qb->orderBy('l.mileage', 'ASC'),
            'year_desc' => $qb->orderBy('l.year', 'DESC'),
            default => $qb->orderBy('l.publishedAt', 'DESC'),
        };
        // The id keeps the order stable between two pages when other values are equal.
        $qb->addOrderBy('l.id', 'DESC')
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage);

        return new Paginator($qb->getQuery(), true);
    }

    /**
     * A listing visible to everybody: only the published ones.
     */
    public function findOnePublished(int $id): ?CarListing
    {
        return $this->publishedQuery()
            ->andWhere('l.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * A member's own listings in every status, newest first, optionally of one status.
     * A member has few listings: there is no pagination.
     *
     * @return list<CarListing>
     */
    public function findByOwner(User $owner, ?ListingStatus $status = null): array
    {
        $qb = $this->createQueryBuilder('l')
            ->addSelect('m', 'b', 'i')
            ->join('l.carModel', 'm')
            ->join('m.brand', 'b')
            ->leftJoin('l.images', 'i')
            ->andWhere('l.owner = :owner')
            ->setParameter('owner', $owner)
            ->orderBy('l.createdAt', 'DESC')
            ->addOrderBy('l.id', 'DESC');

        if (null !== $status) {
            $qb->andWhere('l.status = :status')->setParameter('status', $status);
        }

        return array_values($qb->getQuery()->getResult());
    }

    /**
     * The published listings a member put in their favourites, the last added first. A favourite whose listing is
     * no longer published (sold, suspended, deleted) is not shown, and comes back if the listing is published again.
     *
     * @return list<CarListing>
     */
    public function findFavoritesOf(User $user): array
    {
        return array_values($this->publishedQuery()
            ->addSelect('f.createdAt AS HIDDEN addedAt')
            ->innerJoin(Favorite::class, 'f', 'WITH', 'f.listing = l')
            ->andWhere('f.user = :member')
            ->setParameter('member', $user)
            ->orderBy('addedAt', 'DESC')
            ->addOrderBy('l.id', 'DESC')
            ->getQuery()
            ->getResult());
    }

    /**
     * Published listings by id, in the order of the ids (the comparison keeps the order the member chose).
     * An id that is not published any more is simply missing from the result.
     *
     * @param list<int> $ids
     *
     * @return list<CarListing>
     */
    public function findPublishedByIds(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $byId = [];
        foreach ($this->publishedQuery()->andWhere('l.id IN (:ids)')->setParameter('ids', $ids)->getQuery()->getResult() as $listing) {
            $byId[$listing->getId()] = $listing;
        }

        return array_values(array_filter(array_map(static fn (int $id): ?CarListing => $byId[$id] ?? null, $ids)));
    }

    /**
     * The published listings of one seller (a dealer page), the newest first.
     *
     * @return list<CarListing>
     */
    public function findPublishedOf(User $owner): array
    {
        return array_values($this->publishedQuery()
            ->andWhere('l.owner = :owner')
            ->setParameter('owner', $owner)
            ->orderBy('l.publishedAt', 'DESC')
            ->addOrderBy('l.id', 'DESC')
            ->getQuery()
            ->getResult());
    }

    /**
     * For each seller: how many published listings, and which brands (the cards of the dealer directory).
     *
     * @param list<User> $owners
     *
     * @return array<int, array{count: int, brands: list<string>}> by id of the seller
     */
    public function summaryOfPublishedBy(array $owners): array
    {
        $summary = [];
        foreach ($owners as $owner) {
            $summary[$owner->getId()] = ['count' => 0, 'brands' => []];
        }
        if ([] === $owners) {
            return $summary;
        }

        $rows = $this->createQueryBuilder('l')
            ->select('IDENTITY(l.owner) AS ownerId', 'b.name AS brand', 'COUNT(l.id) AS total')
            ->join('l.carModel', 'm')
            ->join('m.brand', 'b')
            ->andWhere('l.status = :published')
            ->andWhere('l.owner IN (:owners)')
            ->setParameter('published', ListingStatus::PUBLISHED)
            ->setParameter('owners', $owners)
            ->groupBy('l.owner', 'b.name')
            ->orderBy('b.name', 'ASC')
            ->getQuery()
            ->getScalarResult();
        foreach ($rows as $row) {
            $summary[(int) $row['ownerId']]['count'] += (int) $row['total'];
            $summary[(int) $row['ownerId']]['brands'][] = (string) $row['brand'];
        }

        return $summary;
    }

    /**
     * How many views the published listings of a seller got in all (the dealer dashboard).
     */
    public function totalViewsOfPublishedBy(User $owner): int
    {
        return (int) $this->createQueryBuilder('l')
            ->select('COALESCE(SUM(l.viewCount), 0)')
            ->andWhere('l.owner = :owner')
            ->andWhere('l.status = :published')
            ->setParameter('owner', $owner)
            ->setParameter('published', ListingStatus::PUBLISHED)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * How many listings there are in each status (the back-office dashboard).
     *
     * @return array<string, int> status value => count; every status is present, even with 0
     */
    public function countByStatus(): array
    {
        $counts = array_fill_keys(array_map(static fn (ListingStatus $status): string => $status->value, ListingStatus::cases()), 0);
        $rows = $this->createQueryBuilder('l')
            ->select('l.status AS status', 'COUNT(l.id) AS total')
            ->groupBy('l.status')
            ->getQuery()
            ->getArrayResult();
        foreach ($rows as $row) {
            $status = $row['status'];
            $counts[$status instanceof ListingStatus ? $status->value : (string) $status] = (int) $row['total'];
        }

        return $counts;
    }

    /**
     * Every listing, whatever its status, for the back office: optionally of one status, optionally with a word in the
     * title or the name of the seller. The newest first; at most $limit (no pagination yet).
     *
     * @return list<CarListing>
     */
    public function searchForAdmin(?ListingStatus $status, string $word, int $limit = 100): array
    {
        $qb = $this->createQueryBuilder('l')
            ->addSelect('m', 'b', 'o', 'i')
            ->join('l.carModel', 'm')
            ->join('m.brand', 'b')
            ->join('l.owner', 'o')
            ->leftJoin('l.images', 'i')
            ->orderBy('l.createdAt', 'DESC')
            ->addOrderBy('l.id', 'DESC');
        if (null !== $status) {
            $qb->andWhere('l.status = :status')->setParameter('status', $status);
        }
        if ('' !== $word) {
            $qb->andWhere('l.title LIKE :word OR o.lastName LIKE :word OR o.firstName LIKE :word OR o.email LIKE :word')
                ->setParameter('word', '%'.addcslashes($word, '%_').'%');
        }

        $listings = array_values(iterator_to_array(new Paginator($qb->setFirstResult(0)->setMaxResults($limit)->getQuery(), true)));

        return $listings;
    }

    /**
     * The listings waiting for a moderator, the one sent first at the top. "Sent" is the last step into PENDING of the
     * moderation history (not the creation date: a draft can wait a long time before it is sent). The queue is
     * short, so it is sorted here, once the histories are loaded with the listings.
     *
     * @return list<CarListing>
     */
    public function findPending(int $limit = 100): array
    {
        /** @var list<CarListing> $listings */
        $listings = $this->createQueryBuilder('l')
            ->addSelect('m', 'b', 'o', 'i', 'h')
            ->join('l.carModel', 'm')
            ->join('m.brand', 'b')
            ->join('l.owner', 'o')
            ->leftJoin('l.images', 'i')
            ->leftJoin('l.moderationLogs', 'h')
            ->andWhere('l.status = :pending')
            ->setParameter('pending', ListingStatus::PENDING)
            ->getQuery()
            ->getResult();

        usort($listings, static fn (CarListing $a, CarListing $b): int => [$a->getSubmittedAt(), $a->getId()] <=> [$b->getSubmittedAt(), $b->getId()]);

        return \array_slice($listings, 0, $limit);
    }

    /**
     * Counts a view with a direct UPDATE, so "updated at" (which means "edited by the seller") does not change.
     */
    public function incrementViewCount(CarListing $listing): void
    {
        $this->getEntityManager()
            ->createQuery('UPDATE '.CarListing::class.' l SET l.viewCount = l.viewCount + 1 WHERE l.id = :id')
            ->setParameter('id', $listing->getId())
            ->execute();
    }

    /**
     * Published listings with their model, brand and images loaded at once (one query instead of one per card).
     */
    /**
     * What the sitemap needs about the public listings: id, address part, dates. At most 50 000 (the limit of a sitemap).
     *
     * @return list<array{id: int, slug: string, createdAt: \DateTimeImmutable, updatedAt: ?\DateTimeImmutable}>
     */
    public function findForSitemap(): array
    {
        return array_values($this->createQueryBuilder('l')
            ->select('l.id', 'l.slug', 'l.createdAt', 'l.updatedAt')
            ->join('l.owner', 'o')
            ->andWhere('l.status = :published')
            ->andWhere('o.isActive = true')
            ->setParameter('published', ListingStatus::PUBLISHED)
            ->orderBy('l.id', 'DESC')
            ->setMaxResults(50000)
            ->getQuery()
            ->getArrayResult());
    }

    private function publishedQuery(): QueryBuilder
    {
        return $this->createQueryBuilder('l')
            ->addSelect('m', 'b', 'i')
            ->join('l.carModel', 'm')
            ->join('m.brand', 'b')
            ->join('l.owner', 'o')
            ->leftJoin('l.images', 'i')
            ->andWhere('l.status = :published')
            // The listings of a disabled account are hidden, and come back when the account is reactivated.
            ->andWhere('o.isActive = true')
            ->setParameter('published', ListingStatus::PUBLISHED);
    }
}
