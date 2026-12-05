<?php

namespace App\Controller;

use App\Entity\Registration;
use App\Ticket\TicketPdfGenerator;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final class TicketDownloadController
{
    public function __construct(
        private readonly TicketPdfGenerator $pdf,
        private readonly Security $security,
    ) {
    }

    #[Route('/api/registrations/{id}/ticket', name: 'ticket_download', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function __invoke(Registration $registration): Response
    {
        if ($registration->getUser() !== $this->security->getUser()) {
            throw new AccessDeniedHttpException("Ce billet n'est pas le vôtre.");
        }

        $ticket = $registration->getTicket();
        if (null === $ticket || !$registration->getStatus()->givesTicket()) {
            throw new NotFoundHttpException("Aucun billet : l'inscription n'est pas confirmée.");
        }

        return new Response($this->pdf->generate($ticket), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, 'billet-'.$registration->getId().'.pdf'),
        ]);
    }
}
