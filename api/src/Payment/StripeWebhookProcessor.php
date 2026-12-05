<?php

namespace App\Payment;

use App\Entity\ProcessedStripeEvent;
use App\Entity\Registration;
use App\Registration\RegistrationService;
use App\Repository\RegistrationRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Stripe\Event;

/**
 * Applique un événement Stripe dont la signature a déjà été vérifiée.
 * L'identifiant de l'événement et ses effets sont enregistrés dans la même transaction.
 */
final class StripeWebhookProcessor
{
    private const HANDLED = [Event::CHECKOUT_SESSION_COMPLETED, Event::CHECKOUT_SESSION_EXPIRED];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RegistrationRepository $registrations,
        private readonly RegistrationService $service,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function process(Event $event): void
    {
        if (!\in_array($event->type, self::HANDLED, true)) {
            return;
        }

        try {
            $toTicket = $this->em->wrapInTransaction(fn (): ?Registration => $this->apply($event));
        } catch (UniqueConstraintViolationException) {
            // Le même événement est arrivé deux fois en même temps : l'autre requête s'en occupe
            return;
        }

        // Après le COMMIT seulement : le worker doit trouver le billet en base
        if (null !== $toTicket) {
            $this->service->dispatchTicket($toTicket);
        }
    }

    private function apply(Event $event): ?Registration
    {
        if (null !== $this->em->find(ProcessedStripeEvent::class, $event->id)) {
            return null;
        }
        $this->em->persist(new ProcessedStripeEvent($event->id, $event->type));
        // Écrit tout de suite : un doublon simultané bute sur la clé primaire
        $this->em->flush();

        $session = $event->data->object;
        $registrationId = (int) ($session['client_reference_id'] ?? 0);
        $registration = $registrationId > 0 ? $this->registrations->find($registrationId) : null;
        if (null === $registration) {
            // Cas de « stripe trigger » : la session ne correspond à aucune de nos inscriptions
            $this->logger->warning('Événement Stripe sans inscription correspondante.', ['event' => $event->id]);

            return null;
        }

        if (Event::CHECKOUT_SESSION_EXPIRED === $event->type) {
            $this->service->applyExpiration($registration, (string) $session['id']);

            return null;
        }

        if ('paid' !== ($session['payment_status'] ?? null)) {
            return null;
        }

        return $this->service->applyPayment($registration, (string) $session['id']) ? $registration : null;
    }
}
