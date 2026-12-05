<?php

namespace App\Ticket;

use App\Entity\Ticket;
use Dompdf\Dompdf;
use Dompdf\Options;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Twig\Environment;

final class TicketPdfGenerator
{
    public function __construct(private readonly Environment $twig)
    {
    }

    /** @return string contenu binaire du PDF */
    public function generate(Ticket $ticket): string
    {
        $qrCode = (new Builder(writer: new PngWriter(), data: $ticket->getCode(), size: 300, margin: 10))->build();

        $registration = $ticket->getRegistration();
        $html = $this->twig->render('ticket/ticket.html.twig', [
            'event' => $registration->getEvent(),
            'email' => $registration->getUser()->getEmail(),
            'code' => $ticket->getCode(),
            'qrCode' => $qrCode->getDataUri(),
        ]);

        // Aucune ressource distante : le titre ou le lieu saisis ne peuvent pas faire charger une URL
        $dompdf = new Dompdf((new Options())->setIsRemoteEnabled(false)->setDefaultFont('DejaVu Sans'));
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A5');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
