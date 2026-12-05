<?php

namespace App\MessageHandler;

use App\Message\GenerateTicket;
use App\Repository\RegistrationRepository;
use App\Ticket\TicketPdfGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Email;

/**
 * Exécuté par le worker. Le mail est envoyé DIRECTEMENT par le transport SMTP (et non remis en file par
 * MailerInterface) : si le serveur mail est en panne, c'est ce message qui est retenté puis mis dans « failed ».
 */
#[AsMessageHandler]
final class GenerateTicketHandler
{
    public function __construct(
        private readonly RegistrationRepository $registrations,
        private readonly TicketPdfGenerator $pdf,
        private readonly TransportInterface $mailTransport,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function __invoke(GenerateTicket $message): void
    {
        $registration = $this->registrations->find($message->registrationId);
        $ticket = $registration?->getTicket();

        // Inscription annulée entre-temps, ou billet déjà envoyé (message rejoué) : rien à faire
        if (null === $ticket || !$registration->getStatus()->givesTicket() || null !== $ticket->getSentAt()) {
            return;
        }

        $event = $registration->getEvent();
        $this->mailTransport->send((new Email())
            ->from('noreply@eventflow.test')
            ->to($registration->getUser()->getEmail())
            ->subject('Votre billet : '.$event->getTitle())
            ->text("Bonjour,\n\nVotre inscription à « {$event->getTitle()} » est confirmée.\nVotre billet est joint à ce message.")
            ->attach($this->pdf->generate($ticket), 'billet.pdf', 'application/pdf'));

        $ticket->markSent();
        $this->em->flush();
    }
}
