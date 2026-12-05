<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use App\Dto\RegisterInput;
use App\Enum\RegistrationStatus;
use App\Repository\RegistrationRepository;
use App\State\CancelRegistrationProcessor;
use App\State\RegisterProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Inscription d'un membre à un événement.
 *
 * Il n'y a jamais plus d'une ligne par couple (membre, événement) : la contrainte d'unicité le garantit
 * en base. Annuler ne supprime pas la ligne (statut « cancelled »), se réinscrire la réactive.
 */
#[ORM\Entity(repositoryClass: RegistrationRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_registration_user_event', columns: ['user_id', 'event_id'])]
#[ApiResource(
    operations: [
        // La collection est filtrée sur le membre connecté : voir App\Doctrine\OwnRegistrationsExtension
        new GetCollection(security: "is_granted('ROLE_USER')"),
        new Get(security: "is_granted('ROLE_USER') and object.getUser() == user"),
        new Post(security: "is_granted('ROLE_USER')", input: RegisterInput::class, processor: RegisterProcessor::class),
        // DELETE = annulation : la ligne est conservée
        new Delete(security: "is_granted('ROLE_USER') and object.getUser() == user", processor: CancelRegistrationProcessor::class),
    ],
    normalizationContext: ['groups' => ['registration:read'], 'skip_null_values' => false],
    order: ['createdAt' => 'DESC'],
)]
class Registration
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['registration:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Event $event;

    #[ORM\Column(length: 32, enumType: RegistrationStatus::class)]
    private RegistrationStatus $status = RegistrationStatus::Cancelled;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** Fin de la réservation tant que le paiement n'est pas confirmé. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $expiresAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $stripeSessionId = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $checkoutUrl = null;

    #[ORM\OneToOne(mappedBy: 'registration', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private ?Ticket $ticket = null;

    public function __construct(User $user, Event $event)
    {
        $this->user = $user;
        $this->event = $event;
        $this->createdAt = new \DateTimeImmutable();
    }

    /** Événement gratuit : la place est acquise immédiatement. */
    public function confirm(): void
    {
        $this->activate(RegistrationStatus::Confirmed);
        $this->issueTicket();
    }

    /** Événement payant : la place est réservée jusqu'à $expiresAt. */
    public function awaitPayment(\DateTimeImmutable $expiresAt): void
    {
        $this->activate(RegistrationStatus::PendingPayment);
        $this->expiresAt = $expiresAt;
    }

    public function markPaid(): void
    {
        $this->status = RegistrationStatus::Paid;
        $this->expiresAt = null;
        $this->checkoutUrl = null;
        $this->issueTicket();
    }

    public function cancel(): void
    {
        $this->status = RegistrationStatus::Cancelled;
        $this->expiresAt = null;
        $this->checkoutUrl = null;
        // L'ancien QR code ne doit plus ouvrir la porte
        $this->ticket = null;
    }

    public function attachCheckout(string $sessionId, string $url): void
    {
        $this->stripeSessionId = $sessionId;
        $this->checkoutUrl = $url;
    }

    private function activate(RegistrationStatus $status): void
    {
        $this->status = $status;
        $this->createdAt = new \DateTimeImmutable();
        $this->expiresAt = null;
        $this->stripeSessionId = null;
        $this->checkoutUrl = null;
    }

    private function issueTicket(): void
    {
        $this->ticket ??= new Ticket($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getEvent(): Event
    {
        return $this->event;
    }

    #[Groups(['registration:read'])]
    public function getEventId(): ?int
    {
        return $this->event->getId();
    }

    #[Groups(['registration:read'])]
    public function getEventTitle(): string
    {
        return $this->event->getTitle();
    }

    #[Groups(['registration:read'])]
    public function getStatus(): RegistrationStatus
    {
        return $this->status;
    }

    #[Groups(['registration:read'])]
    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    #[Groups(['registration:read'])]
    public function getExpiresAt(): ?\DateTimeImmutable
    {
        return $this->expiresAt;
    }

    #[Groups(['registration:read'])]
    public function getCheckoutUrl(): ?string
    {
        return $this->checkoutUrl;
    }

    public function getStripeSessionId(): ?string
    {
        return $this->stripeSessionId;
    }

    public function getTicket(): ?Ticket
    {
        return $this->ticket;
    }
}
