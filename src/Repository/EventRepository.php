<?php

namespace App\Repository;

use App\Entity\Category;
use App\Entity\Event;
use App\Entity\Registration;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Event>
 */
class EventRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Event::class);
    }

    private function withDetails(): QueryBuilder
    {
        return $this->createQueryBuilder('e')
            ->addSelect('c', 'o')
            ->leftJoin('e.category', 'c')
            ->leftJoin('e.organizer', 'o');
    }

    public function countAll(): int
    {
        return (int) $this->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countUpcoming(): int
    {
        return (int) $this->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->where('e.startDate > :now')
            ->setParameter('now', new \DateTimeImmutable())
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countByCategory(Category $category): int
    {
        return (int) $this->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->where('e.category = :category')
            ->setParameter('category', $category)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countOrganizedBy(\App\Entity\User $user): int
    {
        return (int) $this->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->where('e.organizer = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return list<Event>
     */
    public function findUpcoming(int $limit = 6): array
    {
        return $this->withDetails()
            ->where('e.startDate > :now')
            ->setParameter('now', new \DateTimeImmutable())
            ->orderBy('e.startDate', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Event>
     */
    public function findLatest(int $limit = 6): array
    {
        return $this->withDetails()
            ->orderBy('e.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Event>
     */
    public function findPopular(int $limit = 6): array
    {
        return $this->withDetails()
            ->addSelect('COUNT(r.id) AS HIDDEN regCount')
            ->leftJoin('e.registrations', 'r', 'WITH', 'r.registrationStatus = :confirmed')
            ->setParameter('confirmed', Registration::STATUS_CONFIRMED)
            ->groupBy('e.id', 'c.id', 'o.id')
            ->orderBy('regCount', 'DESC')
            ->addOrderBy('e.startDate', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @param array{q?: ?string, category?: ?int, date_from?: ?string, date_to?: ?string, min_price?: ?float, max_price?: ?float, time?: ?string} $filters
     *
     * @return array{items: list<Event>, total: int, page: int, pages: int}
     */
    public function findFiltered(array $filters, int $page = 1, int $limit = 12, bool $onlyUpcomingByDefault = true): array
    {
        $page = max(1, $page);
        $qb = $this->withDetails();
        $now = new \DateTimeImmutable();

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $qb->andWhere('LOWER(e.title) LIKE :q OR LOWER(e.location) LIKE :q OR LOWER(e.description) LIKE :q')
                ->setParameter('q', '%'.mb_strtolower($q).'%');
        }

        if (!empty($filters['category'])) {
            $qb->andWhere('e.category = :category')
                ->setParameter('category', (int) $filters['category']);
        }

        $dateFrom = $this->parseDate($filters['date_from'] ?? null, false);
        if ($dateFrom !== null) {
            $qb->andWhere('e.startDate >= :dateFrom')
                ->setParameter('dateFrom', $dateFrom);
        }

        $dateTo = $this->parseDate($filters['date_to'] ?? null, true);
        if ($dateTo !== null) {
            $qb->andWhere('e.startDate <= :dateTo')
                ->setParameter('dateTo', $dateTo);
        }

        if (isset($filters['min_price']) && $filters['min_price'] !== null && $filters['min_price'] !== '') {
            $qb->andWhere('e.price >= :minPrice')
                ->setParameter('minPrice', (string) max(0, (float) $filters['min_price']));
        }

        if (isset($filters['max_price']) && $filters['max_price'] !== null && $filters['max_price'] !== '') {
            $qb->andWhere('e.price <= :maxPrice')
                ->setParameter('maxPrice', (string) max(0, (float) $filters['max_price']));
        }

        $time = $filters['time'] ?? ($onlyUpcomingByDefault ? 'upcoming' : 'all');
        if ($time === 'upcoming') {
            $qb->andWhere('e.startDate > :now')->setParameter('now', $now);
        } elseif ($time === 'past') {
            $qb->andWhere('e.startDate <= :now')->setParameter('now', $now);
        }

        $paginator = new \Doctrine\ORM\Tools\Pagination\Paginator(
            $qb->orderBy('CASE WHEN e.startDate > CURRENT_TIMESTAMP() THEN 0 ELSE 1 END', 'ASC')
                ->addOrderBy('e.startDate', 'ASC')
                ->getQuery()
                ->setFirstResult(($page - 1) * $limit)
                ->setMaxResults($limit),
            true
        );
        $total = count($paginator);

        return [
            'items' => iterator_to_array($paginator, false),
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / $limit)),
        ];
    }

    /**
     * @return list<Event>
     */
    public function findByCategory(Category $category, int $limit = 12): array
    {
        return $this->withDetails()
            ->where('e.category = :category')
            ->setParameter('category', $category)
            ->orderBy('CASE WHEN e.startDate > CURRENT_TIMESTAMP() THEN 0 ELSE 1 END', 'ASC')
            ->addOrderBy('e.startDate', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<array{name: string, count: int}>
     */
    public function countPerCategory(): array
    {
        $rows = $this->createQueryBuilder('e')
            ->select('c.name AS name, COUNT(e.id) AS total')
            ->join('e.category', 'c')
            ->groupBy('c.id', 'c.name')
            ->orderBy('total', 'DESC')
            ->getQuery()
            ->getResult();

        return array_map(
            static fn (array $row): array => ['name' => (string) $row['name'], 'count' => (int) $row['total']],
            $rows
        );
    }

    /**
     * @return list<Event>
     */
    public function findUpcomingForDashboard(int $limit = 5): array
    {
        return $this->withDetails()
            ->where('e.startDate > :now')
            ->setParameter('now', new \DateTimeImmutable())
            ->orderBy('e.startDate', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    private function parseDate(mixed $value, bool $endOfDay): ?\DateTimeImmutable
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($value));

        if ($date === false) {
            return null;
        }

        return $endOfDay ? $date->setTime(23, 59, 59) : $date->setTime(0, 0, 0);
    }
}
