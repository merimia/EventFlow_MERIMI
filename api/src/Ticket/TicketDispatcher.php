<?php

namespace App\Ticket;

use App\Entity\Ticket;
use App\Message\GenerateTicket;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Choix en cas de panne de RabbitMQ : l'inscription RÉUSSIT quand même. Le billet reste marqué
 * « non déposé » en base et la commande app:maintenance le redépose quand la file revient.
 */
final class TicketDispatcher
{
    public function __construct(
        private readonly MessageBusInterface $bus,
        private readonly EntityManagerInterface $em,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function dispatch(Ticket $ticket): bool
    {
        $registrationId = (int) $ticket->getRegistration()->getId();

        try {
            $this->bus->dispatch(new GenerateTicket($registrationId));
        } catch (\Throwable $e) {
            $this->logger->error('File de messages injoignable, billet à redéposer.', [
                'registration' => $registrationId,
                'exception' => $e,
            ]);

            return false;
        }

        $ticket->markQueued();
        $this->em->flush();

        return true;
    }
}
