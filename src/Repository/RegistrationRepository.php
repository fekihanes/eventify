<?php

namespace App\Repository;

use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Registration>
 */
class RegistrationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Registration::class);
    }

    public function countConfirmed(): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.registrationStatus = :status')
            ->setParameter('status', Registration::STATUS_CONFIRMED)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countConfirmedForEvent(Event $event): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.event = :event')
            ->andWhere('r.registrationStatus = :status')
            ->setParameter('event', $event)
            ->setParameter('status', Registration::STATUS_CONFIRMED)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countConfirmedForUser(User $user): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.user = :user')
            ->andWhere('r.registrationStatus = :status')
            ->setParameter('user', $user)
            ->setParameter('status', Registration::STATUS_CONFIRMED)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findOneForUserAndEvent(User $user, Event $event): ?Registration
    {
        return $this->findOneBy(['user' => $user, 'event' => $event]);
    }

    /**
     * @return list<Registration>
     */
    public function findConfirmedByUser(User $user): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('e', 'c')
            ->join('r.event', 'e')
            ->leftJoin('e.category', 'c')
            ->where('r.user = :user')
            ->andWhere('r.registrationStatus = :status')
            ->setParameter('user', $user)
            ->setParameter('status', Registration::STATUS_CONFIRMED)
            ->orderBy('e.startDate', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Registration>
     */
    public function findFavoritesByUser(User $user): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('e', 'c')
            ->join('r.event', 'e')
            ->leftJoin('e.category', 'c')
            ->where('r.user = :user')
            ->andWhere('r.isFavorite = true')
            ->setParameter('user', $user)
            ->orderBy('r.registeredAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array<int, array{favorite: bool, registered: bool}>
     */
    public function getFlagsForUser(User $user, array $events): array
    {
        $eventIds = array_values(array_filter(array_map(
            static fn (Event $event): ?int => $event->getId(),
            $events
        )));

        if ($eventIds === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('r')
            ->select('IDENTITY(r.event) AS eventId, r.isFavorite, r.registrationStatus')
            ->where('r.user = :user')
            ->andWhere('r.event IN (:events)')
            ->setParameter('user', $user)
            ->setParameter('events', $eventIds)
            ->getQuery()
            ->getArrayResult();

        $flags = [];
        foreach ($rows as $row) {
            $flags[(int) $row['eventId']] = [
                'favorite' => (bool) $row['isFavorite'],
                'registered' => $row['registrationStatus'] === Registration::STATUS_CONFIRMED,
            ];
        }

        return $flags;
    }

    /**
     * @return list<Registration>
     */
    public function findRecent(int $limit = 6): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('u', 'e')
            ->join('r.user', 'u')
            ->join('r.event', 'e')
            ->where('r.registrationStatus = :status')
            ->setParameter('status', Registration::STATUS_CONFIRMED)
            ->orderBy('r.registeredAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array{labels: list<string>, data: list<int>}
     */
    public function getRegistrationsPerMonth(int $months = 12): array
    {
        $start = (new \DateTimeImmutable('first day of this month'))->modify(sprintf('-%d months', $months - 1));

        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            "SELECT DATE_FORMAT(registered_at, '%Y-%m') AS ym, COUNT(id) AS total
             FROM registration
             WHERE registration_status = :status AND registered_at >= :start
             GROUP BY ym",
            ['status' => Registration::STATUS_CONFIRMED, 'start' => $start->format('Y-m-d H:i:s')]
        );

        $counts = [];
        foreach ($rows as $row) {
            $counts[$row['ym']] = (int) $row['total'];
        }

        $labels = [];
        $data = [];
        for ($i = 0; $i < $months; ++$i) {
            $month = $start->modify(sprintf('+%d months', $i));
            $labels[] = $month->format('M Y');
            $data[] = $counts[$month->format('Y-m')] ?? 0;
        }

        return ['labels' => $labels, 'data' => $data];
    }

    /**
     * @return array{labels: list<string>, data: list<int>}
     */
    public function getRegistrationsPerCategory(): array
    {
        $rows = $this->createQueryBuilder('r')
            ->select('c.name AS name, COUNT(r.id) AS total')
            ->join('r.event', 'e')
            ->join('e.category', 'c')
            ->where('r.registrationStatus = :status')
            ->setParameter('status', Registration::STATUS_CONFIRMED)
            ->groupBy('c.id', 'c.name')
            ->orderBy('total', 'DESC')
            ->getQuery()
            ->getArrayResult();

        return [
            'labels' => array_map(static fn (array $row): string => (string) $row['name'], $rows),
            'data' => array_map(static fn (array $row): int => (int) $row['total'], $rows),
        ];
    }

    /**
     * @return array{labels: list<string>, data: list<int>}
     */
    public function getPopularEvents(int $limit = 6): array
    {
        $rows = $this->createQueryBuilder('r')
            ->select('e.title AS title, COUNT(r.id) AS total')
            ->join('r.event', 'e')
            ->where('r.registrationStatus = :status')
            ->setParameter('status', Registration::STATUS_CONFIRMED)
            ->groupBy('e.id', 'e.title')
            ->orderBy('total', 'DESC')
            ->addOrderBy('e.title', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();

        return [
            'labels' => array_map(static fn (array $row): string => (string) $row['title'], $rows),
            'data' => array_map(static fn (array $row): int => (int) $row['total'], $rows),
        ];
    }

    /**
     * @return list<Registration>
     */
    public function findFilteredForAdmin(?string $status, int $limit = 200): array
    {
        $qb = $this->createQueryBuilder('r')
            ->addSelect('u', 'e')
            ->join('r.user', 'u')
            ->join('r.event', 'e')
            ->orderBy('r.registeredAt', 'DESC')
            ->setMaxResults($limit);

        if ($status === 'confirmed') {
            $qb->andWhere('r.registrationStatus = :status')->setParameter('status', Registration::STATUS_CONFIRMED);
        } elseif ($status === 'favorite') {
            $qb->andWhere('r.isFavorite = true');
        }

        return $qb->getQuery()->getResult();
    }
}
