<?php

namespace App\Command;

use App\Registration\RegistrationService;
use App\Repository\TicketRepository;
use App\Ticket\TicketDispatcher;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/** Lancée chaque minute par le service « scheduler » de compose.yaml. */
#[AsCommand(name: 'app:maintenance', description: 'Libère les paiements abandonnés et redépose les billets en attente')]
final class MaintenanceCommand
{
    public function __construct(
        private readonly RegistrationService $registrations,
        private readonly TicketRepository $tickets,
        private readonly TicketDispatcher $dispatcher,
    ) {
    }

    public function __invoke(OutputInterface $output): int
    {
        $released = $this->registrations->releaseExpired();

        $queued = 0;
        // La marge évite de doubler une requête en train de déposer son message
        foreach ($this->tickets->findNeverQueued(new \DateTimeImmutable('-30 seconds')) as $ticket) {
            if ($this->dispatcher->dispatch($ticket)) {
                ++$queued;
            }
        }

        $output->writeln("$released place(s) libérée(s), $queued billet(s) redéposé(s)");

        return Command::SUCCESS;
    }
}
