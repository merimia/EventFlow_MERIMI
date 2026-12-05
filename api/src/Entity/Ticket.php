<?php

namespace App\Entity;

use App\Repository\TicketRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Billet d'entrée. Créé dans la même transaction que la confirmation de l'inscription :
 * même si RabbitMQ est en panne, la demande d'envoi n'est jamais perdue (voir App\Ticket\TicketDispatcher).
 */
#[ORM\Entity(repositoryClass: TicketRepository::class)]
class Ticket
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne(inversedBy: 'ticket')]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'CASCADE')]
    private Registration $registration;

    /** UUID v4 : unique et non devinable. C'est le contenu du QR code. */
    #[ORM\Column(length: 36, unique: true)]
    private string $code;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** Message déposé dans la file. Null = à redéposer (RabbitMQ était injoignable). */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $queuedAt = null;

    /** Mail parti. Un message rejoué ne renvoie pas le billet. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $sentAt = null;

    /** Premier passage à l'entrée. Écrit uniquement par TicketRepository::markScanned (atomique). */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $scannedAt = null;

    public function __construct(Registration $registration)
    {
        $this->registration = $registration;
        $this->code = Uuid::v4()->toRfc4122();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRegistration(): Registration
    {
        return $this->registration;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getQueuedAt(): ?\DateTimeImmutable
    {
        return $this->queuedAt;
    }

    public function markQueued(): void
    {
        $this->queuedAt = new \DateTimeImmutable();
    }

    public function getSentAt(): ?\DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function markSent(): void
    {
        $this->sentAt = new \DateTimeImmutable();
    }

    public function getScannedAt(): ?\DateTimeImmutable
    {
        return $this->scannedAt;
    }
}
