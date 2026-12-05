<?php

namespace App\Command;

use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\HttpClient\HttpClient;

/** Démonstration du bonus A : plusieurs scanners présentent le même billet au même instant. */
#[When(env: 'dev')]
#[AsCommand(name: 'app:demo:double-scan', description: 'Scanne le même billet plusieurs fois en parallèle')]
final class DoubleScanDemoCommand
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $users,
        private readonly JWTTokenManagerInterface $tokens,
    ) {
    }

    public function __invoke(
        OutputInterface $output,
        #[Option] int $scanners = 10,
        #[Option] string $url = 'http://localhost:8000',
    ): int {
        $scanner = $this->users->findOneBy(['email' => 'scanner@eventflow.test']);
        if (null === $scanner) {
            $output->writeln('Compte scanner absent : lancez app:seed.');

            return Command::FAILURE;
        }

        $event = (new Event())
            ->setTitle('Démo double scan '.date('H:i:s'))
            ->setLocation('Parking IUT')
            ->setCapacity(1)
            ->setStartsAt(new \DateTimeImmutable('+30 days'));
        $member = $this->users->findOneBy(['email' => 'double-scan@eventflow.test'])
            // Compte sans mot de passe utilisable : il ne sert qu'à porter le billet
            ?? new User('double-scan@eventflow.test');
        $registration = new Registration($member, $event);
        $registration->confirm();
        // Pas de mail pour ce billet de démonstration
        $registration->getTicket()?->markQueued();
        $registration->getTicket()?->markSent();
        foreach ([$event, $member, $registration] as $entity) {
            $this->em->persist($entity);
        }
        $this->em->flush();

        $client = HttpClient::create(maxHostConnections: $scanners);
        $responses = [];
        for ($i = 0; $i < $scanners; ++$i) {
            $responses[] = $client->request('POST', $url.'/api/tickets/scan', [
                'auth_bearer' => $this->tokens->create($scanner),
                'json' => ['code' => $registration->getTicket()?->getCode()],
            ]);
        }

        $results = [];
        foreach ($responses as $response) {
            $result = $response->toArray()['result'];
            $results[$result] = ($results[$result] ?? 0) + 1;
        }
        foreach ($results as $result => $total) {
            $output->writeln("$result : $total");
        }

        return 1 === ($results['valid'] ?? 0) ? Command::SUCCESS : Command::FAILURE;
    }
}
