<?php

namespace App\Command;

use App\Entity\Event;
use App\Entity\User;
use App\Repository\RegistrationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Démonstration du ticket 1 : N membres cliquent en même temps sur un événement de jauge 3.
 * Les requêtes passent par HTTP, comme de vrais navigateurs.
 */
#[When(env: 'dev')]
#[AsCommand(name: 'app:demo:concurrency', description: 'Lance des inscriptions simultanées sur un événement de jauge limitée')]
final class ConcurrencyDemoCommand
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RegistrationRepository $registrations,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly JWTTokenManagerInterface $tokens,
    ) {
    }

    public function __invoke(
        OutputInterface $output,
        #[Option] int $users = 20,
        #[Option] int $capacity = 3,
        #[Option] string $url = 'http://localhost:8000',
    ): int {
        // Un événement neuf à chaque démonstration : le résultat ne dépend pas des essais précédents
        $event = (new Event())
            ->setTitle('Démo concurrence '.date('H:i:s'))
            ->setLocation('Parking IUT')
            ->setCapacity($capacity)
            ->setStartsAt(new \DateTimeImmutable('+30 days'));
        $this->em->persist($event);

        $members = [];
        $password = null;
        for ($i = 1; $i <= $users; ++$i) {
            $email = "concurrence$i@eventflow.test";
            $member = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
            if (null === $member) {
                $member = new User($email);
                // Mot de passe aléatoire : la démo fabrique les tokens elle-même
                $password ??= $this->hasher->hashPassword($member, bin2hex(random_bytes(16)));
                $member->setPassword($password);
                $this->em->persist($member);
            }
            $members[] = $member;
        }
        $this->em->flush();

        /** @var HttpClientInterface $client */
        $client = HttpClient::create(maxHostConnections: $users);
        $responses = [];
        foreach ($members as $member) {
            // Les requêtes sont toutes lancées avant qu'on lise la moindre réponse
            $responses[] = $client->request('POST', $url.'/api/registrations', [
                'auth_bearer' => $this->tokens->create($member),
                'headers' => ['Content-Type' => 'application/ld+json'],
                'body' => json_encode(['eventId' => $event->getId()], \JSON_THROW_ON_ERROR),
            ]);
        }

        $statuses = [];
        foreach ($responses as $response) {
            $status = $response->getStatusCode();
            $statuses[$status] = ($statuses[$status] ?? 0) + 1;
        }
        ksort($statuses);

        foreach ($statuses as $status => $total) {
            $output->writeln("HTTP $status : $total réponse(s)");
        }
        $registered = $this->registrations->countActive($event);
        $expected = min($users, $capacity);
        $output->writeln("Inscrits en base : $registered (attendu : $expected)");

        return $registered === $expected ? Command::SUCCESS : Command::FAILURE;
    }
}
