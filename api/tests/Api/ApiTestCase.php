<?php

namespace App\Tests\Api;

use ApiPlatform\Test\ApiTestCase as BaseApiTestCase;
use ApiPlatform\Test\Client;
use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\User;
use App\Tests\Fake\FakePaymentGateway;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

/**
 * Base commune des tests d'API : base SQLite remise à zéro avant chaque test
 * + helper pour obtenir un client authentifié par JWT.
 */
abstract class ApiTestCase extends BaseApiTestCase
{
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);

        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $schemaTool = new SchemaTool($this->em);
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);

        FakePaymentGateway::reset();
    }

    protected function createEvent(int $capacity = 10, int $priceCents = 0, string $when = '+1 week'): Event
    {
        $event = (new Event())
            ->setTitle('Atelier test')
            ->setLocation('Salle 101')
            ->setCapacity($capacity)
            ->setPriceCents($priceCents)
            ->setStartsAt(new \DateTimeImmutable($when));
        $this->em->persist($event);
        $this->em->flush();

        return $event;
    }

    /** @return array<string, mixed> */
    protected function register(Client $client, Event $event): array
    {
        $response = $client->request('POST', '/api/registrations', [
            'json' => ['eventId' => $event->getId()],
            'headers' => ['Content-Type' => 'application/ld+json'],
        ]);

        return $response->toArray(false);
    }

    /** Relit une inscription depuis la base (les requêtes HTTP utilisent un autre kernel). */
    protected function findRegistration(int $id): Registration
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $registration = $em->find(Registration::class, $id);
        self::assertNotNull($registration);

        return $registration;
    }

    protected function createUser(string $email, string $password = 'password', array $roles = []): User
    {
        $user = (new User($email))->setRoles($roles);
        $hasher = self::getContainer()->get('security.user_password_hasher');
        $user->setPassword($hasher->hashPassword($user, $password));
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    /** Se connecte via la vraie route /api/login et renvoie un client qui envoie le JWT. */
    protected function createAuthenticatedClient(string $email, string $password = 'password'): Client
    {
        $client = static::createClient();
        $response = $client->request('POST', '/api/login', ['json' => ['email' => $email, 'password' => $password]]);
        $token = $response->toArray()['token'];

        $client->setDefaultOptions(['auth_bearer' => $token]);

        return $client;
    }
}
