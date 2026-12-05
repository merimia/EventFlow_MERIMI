<?php

namespace App\Repository;

use App\Entity\Ticket;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Ticket>
 */
class TicketRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Ticket::class);
    }

    /**
     * Valide un billet une seule fois. La condition « pas encore scanné » et l'écriture tiennent dans
     * un seul UPDATE : de deux scanners simultanés, la base n'en laisse passer qu'un.
     *
     * @return bool true si CET appel a validé le billet
     */
    public function markScanned(string $code, \DateTimeImmutable $at): bool
    {
        return 1 === $this->getEntityManager()
            ->createQuery('UPDATE '.Ticket::class.' t SET t.scannedAt = :at WHERE t.code = :code AND t.scannedAt IS NULL')
            ->setParameter('at', $at, Types::DATETIME_IMMUTABLE)
            ->setParameter('code', $code)
            ->execute();
    }

    /**
     * Billets dont le message n'a jamais pu être déposé dans la file.
     *
     * @return list<Ticket>
     */
    public function findNeverQueued(\DateTimeImmutable $createdBefore): array
    {
        return $this->createQueryBuilder('t')
            ->where('t.queuedAt IS NULL')
            ->andWhere('t.sentAt IS NULL')
            ->andWhere('t.createdAt <= :before')
            ->setParameter('before', $createdBefore)
            ->getQuery()
            ->getResult();
    }
}
