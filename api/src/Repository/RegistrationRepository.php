<?php

namespace App\Repository;

use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\User;
use App\Enum\RegistrationStatus;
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

    /** Nombre de places occupées (les paiements en attente comptent dans la jauge). */
    public function countActive(Event $event): int
    {
        return $this->count(['event' => $event, 'status' => RegistrationStatus::active()]);
    }

    /**
     * Places occupées pour plusieurs événements, en une seule requête.
     *
     * @param list<Event> $events
     *
     * @return array<int, int> id d'événement => nombre
     */
    public function countActiveByEvent(array $events): array
    {
        if ([] === $events) {
            return [];
        }

        $rows = $this->createQueryBuilder('r')
            ->select('IDENTITY(r.event) AS eventId', 'COUNT(r.id) AS total')
            ->where('r.event IN (:events)')
            ->andWhere('r.status IN (:statuses)')
            ->setParameter('events', $events)
            ->setParameter('statuses', RegistrationStatus::active())
            ->groupBy('r.event')
            ->getQuery()
            ->getArrayResult();

        return array_map('intval', array_column($rows, 'total', 'eventId'));
    }

    /**
     * @param list<Event> $events
     *
     * @return array<int, Registration> id d'événement => inscription active du membre
     */
    public function findActiveForUserByEvent(User $user, array $events): array
    {
        if ([] === $events) {
            return [];
        }

        $byEvent = [];
        foreach ($this->findBy(['user' => $user, 'event' => $events, 'status' => RegistrationStatus::active()]) as $registration) {
            $byEvent[(int) $registration->getEventId()] = $registration;
        }

        return $byEvent;
    }

    /** @return list<Registration> */
    public function findExpiredPending(\DateTimeImmutable $now): array
    {
        return $this->createQueryBuilder('r')
            ->where('r.status = :status')
            ->andWhere('r.expiresAt < :now')
            ->setParameter('status', RegistrationStatus::PendingPayment)
            ->setParameter('now', $now)
            ->getQuery()
            ->getResult();
    }
}
