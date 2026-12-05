<?php

namespace App\Registration;

use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\User;
use App\Enum\RegistrationStatus;
use App\Payment\PaymentAlreadyCompleted;
use App\Payment\PaymentGateway;
use App\Payment\PaymentUnavailable;
use App\Repository\RegistrationRepository;
use App\Ticket\TicketDispatcher;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Toutes les règles d'inscription.
 *
 * Concurrence : chaque modification de la jauge se fait dans une transaction qui commence par verrouiller
 * la ligne de l'événement (SELECT ... FOR UPDATE). Deux inscriptions au même événement passent donc l'une
 * après l'autre : la seconde compte les places APRÈS le COMMIT de la première.
 *
 * Aucun appel réseau (Stripe, RabbitMQ) n'est fait pendant que le verrou est tenu.
 */
final class RegistrationService
{
    /** Stripe impose au moins 30 minutes avant l'expiration d'une session Checkout. */
    private const PAYMENT_DELAY = '+31 minutes';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RegistrationRepository $registrations,
        private readonly PaymentGateway $payments,
        private readonly TicketDispatcher $tickets,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function register(User $user, int $eventId): Registration
    {
        try {
            // Les refus sont RENVOYÉS et non levés : une exception dans la transaction fermerait l'EntityManager
            $result = $this->em->wrapInTransaction(function () use ($user, $eventId): Registration|RegistrationRefused {
                $event = $this->em->find(Event::class, $eventId, LockMode::PESSIMISTIC_WRITE);
                if (null === $event) {
                    return RegistrationRefused::eventNotFound();
                }
                if ($event->isPast()) {
                    return RegistrationRefused::eventPassed();
                }

                $registration = $this->registrations->findOneBy(['user' => $user, 'event' => $event]);
                if ($registration?->getStatus()->isActive()) {
                    return RegistrationRefused::alreadyRegistered();
                }
                if ($this->registrations->countActive($event) >= $event->getCapacity()) {
                    return RegistrationRefused::full();
                }

                $registration ??= new Registration($user, $event);
                if ($event->isFree()) {
                    $registration->confirm();
                } else {
                    $registration->awaitPayment(new \DateTimeImmutable(self::PAYMENT_DELAY));
                }
                $this->em->persist($registration);

                return $registration;
            });
        } catch (UniqueConstraintViolationException) {
            // Filet de sécurité : la base refuse le doublon même si le code PHP l'avait laissé passer
            throw RegistrationRefused::alreadyRegistered();
        }

        if ($result instanceof RegistrationRefused) {
            throw $result;
        }

        if (RegistrationStatus::PendingPayment === $result->getStatus()) {
            $this->startCheckout($result);
        } else {
            $this->dispatchTicket($result);
        }

        return $result;
    }

    public function cancel(Registration $registration): void
    {
        if (!$registration->getStatus()->isActive()) {
            return;
        }
        if ($registration->getEvent()->isPast()) {
            throw RegistrationRefused::eventPassed();
        }
        if (RegistrationStatus::Paid === $registration->getStatus()) {
            throw RegistrationRefused::alreadyPaid();
        }
        if (null !== $registration->getTicket()?->getScannedAt()) {
            throw RegistrationRefused::ticketUsed();
        }

        // On ferme d'abord la page de paiement : personne ne doit pouvoir payer une place libérée
        $sessionId = $registration->getStripeSessionId();
        if (RegistrationStatus::PendingPayment === $registration->getStatus() && null !== $sessionId) {
            try {
                $this->payments->expireCheckoutSession($sessionId);
            } catch (PaymentAlreadyCompleted) {
                throw RegistrationRefused::alreadyPaid();
            } catch (PaymentUnavailable $e) {
                throw RegistrationRefused::paymentUnavailable($e);
            }
        }

        if (!$this->release($registration)) {
            throw RegistrationRefused::alreadyPaid();
        }
    }

    /**
     * Appelé par le webhook Stripe, dans sa transaction.
     *
     * @return bool true si un billet doit être envoyé
     */
    public function applyPayment(Registration $registration, string $sessionId): bool
    {
        $this->lock($registration);

        // Un compte Stripe de test peut servir à plusieurs installations (poste, CI, binôme) : leurs numéros
        // d'inscription se répètent, seul l'identifiant de session désigne la bonne
        if ($registration->getStripeSessionId() !== $sessionId) {
            $this->logger->warning('Paiement reçu pour une session inconnue de cette inscription : ignoré.', [
                'registration' => $registration->getId(),
                'session' => $sessionId,
            ]);

            return false;
        }

        if ($registration->getStatus()->givesTicket()) {
            return false;
        }

        $event = $registration->getEvent();
        if (RegistrationStatus::Cancelled === $registration->getStatus()
            && $this->registrations->countActive($event) >= $event->getCapacity()) {
            $this->logger->critical('Paiement reçu pour une inscription annulée sur un événement complet : à rembourser.', [
                'registration' => $registration->getId(),
            ]);

            return false;
        }

        $registration->markPaid();

        return true;
    }

    /** Stripe a fermé la session sans paiement : la place est libérée. */
    public function applyExpiration(Registration $registration, string $sessionId): void
    {
        $this->lock($registration);

        if (RegistrationStatus::PendingPayment === $registration->getStatus() && $registration->getStripeSessionId() === $sessionId) {
            $registration->cancel();
        }
    }

    /** Libère les places dont le paiement n'a pas abouti à temps. Renvoie le nombre de places libérées. */
    public function releaseExpired(): int
    {
        $released = 0;
        foreach ($this->registrations->findExpiredPending(new \DateTimeImmutable()) as $registration) {
            $sessionId = $registration->getStripeSessionId();
            try {
                if (null !== $sessionId) {
                    $this->payments->expireCheckoutSession($sessionId);
                }
            } catch (PaymentAlreadyCompleted) {
                $this->logger->warning('Paiement terminé mais webhook pas encore reçu.', ['registration' => $registration->getId()]);
                continue;
            } catch (PaymentUnavailable $e) {
                // Sans réponse de Stripe on ne sait pas si le membre a payé : on réessaiera
                $this->logger->warning('Stripe injoignable, place conservée.', ['exception' => $e]);
                continue;
            }

            if ($this->release($registration)) {
                ++$released;
            }
        }

        return $released;
    }

    public function dispatchTicket(Registration $registration): void
    {
        $ticket = $registration->getTicket();
        if (null !== $ticket) {
            $this->tickets->dispatch($ticket);
        }
    }

    private function startCheckout(Registration $registration): void
    {
        $expiresAt = $registration->getExpiresAt();
        \assert(null !== $expiresAt);

        try {
            $session = $this->payments->createCheckoutSession($registration, $expiresAt);
        } catch (PaymentUnavailable $e) {
            $this->logger->error('Création de la session de paiement impossible.', ['exception' => $e]);
            // La place est rendue tout de suite : le membre pourra simplement réessayer
            $this->release($registration);

            throw RegistrationRefused::paymentUnavailable($e);
        }

        $registration->attachCheckout($session->id, $session->url);
        $this->em->flush();
    }

    /** @return bool false si l'inscription a été payée entre-temps */
    private function release(Registration $registration): bool
    {
        return $this->em->wrapInTransaction(function () use ($registration): bool {
            $this->lock($registration);
            if (RegistrationStatus::Paid === $registration->getStatus()) {
                return false;
            }
            $registration->cancel();

            return true;
        });
    }

    /** Verrouille l'événement puis relit l'inscription, qui a pu changer pendant l'attente. */
    private function lock(Registration $registration): void
    {
        $this->em->lock($registration->getEvent(), LockMode::PESSIMISTIC_WRITE);
        $this->em->refresh($registration);
    }
}
