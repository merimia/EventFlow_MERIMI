<?php

namespace App\Controller;

use App\Repository\TicketRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Contrôle à l'entrée : POST /api/tickets/scan {"code": "..."}.
 * Réponse 200 dans les trois cas, le champ « result » vaut valid, already_used ou unknown.
 * Un billet annulé n'existe plus en base : il est « inconnu ».
 */
#[AsController]
final class TicketScanController
{
    public function __construct(private readonly TicketRepository $tickets)
    {
    }

    #[Route('/api/tickets/scan', name: 'ticket_scan', methods: ['POST'])]
    #[IsGranted('ROLE_SCANNER')]
    public function __invoke(Request $request): JsonResponse
    {
        $code = $request->toArray()['code'] ?? null;
        $code = \is_string($code) ? strtolower(trim($code)) : '';
        if ('' === $code || \strlen($code) > 36) {
            return new JsonResponse(['result' => 'unknown']);
        }

        $validated = $this->tickets->markScanned($code, new \DateTimeImmutable());
        $ticket = $this->tickets->findOneBy(['code' => $code]);
        if (null === $ticket) {
            return new JsonResponse(['result' => 'unknown']);
        }

        $registration = $ticket->getRegistration();

        return new JsonResponse([
            'result' => $validated ? 'valid' : 'already_used',
            'firstScanAt' => $ticket->getScannedAt()?->format(\DATE_ATOM),
            'eventTitle' => $registration->getEvent()->getTitle(),
            'holderEmail' => $registration->getUser()->getEmail(),
        ]);
    }
}
