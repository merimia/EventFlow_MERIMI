<?php

namespace App\Tests\Api;

use App\Enum\RegistrationStatus;

/** Ticket 1 : inscription et jauge. */
final class RegistrationTest extends ApiTestCase
{
    public function testMemberCanRegisterAndSeesRemainingPlaces(): void
    {
        $this->createUser('alice@eventflow.test');
        $event = $this->createEvent(capacity: 3);
        $client = $this->createAuthenticatedClient('alice@eventflow.test');

        $registration = $this->register($client, $event);

        $this->assertResponseStatusCodeSame(201);
        self::assertSame('confirmed', $registration['status']);

        $client->request('GET', '/api/events/'.$event->getId());
        $this->assertJsonContains(['remainingPlaces' => 2, 'myRegistrationStatus' => 'confirmed']);

        $client->request('GET', '/api/events');
        $this->assertJsonContains(['member' => [['remainingPlaces' => 2]]]);
    }

    public function testRegistrationIsRefusedWhenEventIsFull(): void
    {
        $this->createUser('alice@eventflow.test');
        $this->createUser('bob@eventflow.test');
        $event = $this->createEvent(capacity: 1);

        $this->register($this->createAuthenticatedClient('alice@eventflow.test'), $event);
        $this->assertResponseStatusCodeSame(201);

        $error = $this->register($this->createAuthenticatedClient('bob@eventflow.test'), $event);

        $this->assertResponseStatusCodeSame(409);
        self::assertSame("L'événement est complet.", $error['detail']);
    }

    public function testCannotRegisterTwice(): void
    {
        $this->createUser('alice@eventflow.test');
        $event = $this->createEvent();
        $client = $this->createAuthenticatedClient('alice@eventflow.test');

        $this->register($client, $event);
        $error = $this->register($client, $event);

        $this->assertResponseStatusCodeSame(409);
        self::assertSame('Vous êtes déjà inscrit à cet événement.', $error['detail']);
    }

    public function testPastEventRefusesRegistration(): void
    {
        $this->createUser('alice@eventflow.test');
        $event = $this->createEvent(when: '-1 day');

        $this->register($this->createAuthenticatedClient('alice@eventflow.test'), $event);

        $this->assertResponseStatusCodeSame(422);
    }

    public function testCancellingFreesThePlaceAndAllowsRegisteringAgain(): void
    {
        $this->createUser('alice@eventflow.test');
        $event = $this->createEvent(capacity: 1);
        $client = $this->createAuthenticatedClient('alice@eventflow.test');
        $id = $this->register($client, $event)['id'];

        $client->request('DELETE', '/api/registrations/'.$id);
        $this->assertResponseStatusCodeSame(204);
        self::assertSame(RegistrationStatus::Cancelled, $this->findRegistration($id)->getStatus());

        $client->request('GET', '/api/events/'.$event->getId());
        $this->assertJsonContains(['remainingPlaces' => 1]);

        $again = $this->register($client, $event);
        $this->assertResponseStatusCodeSame(201);
        self::assertSame($id, $again['id']);
    }

    public function testMemberCannotSeeOrCancelRegistrationsOfOthers(): void
    {
        $this->createUser('alice@eventflow.test');
        $this->createUser('bob@eventflow.test');
        $event = $this->createEvent();
        $id = $this->register($this->createAuthenticatedClient('alice@eventflow.test'), $event)['id'];

        $bob = $this->createAuthenticatedClient('bob@eventflow.test');

        $bob->request('GET', '/api/registrations');
        $this->assertJsonContains(['totalItems' => 0]);

        $bob->request('GET', '/api/registrations/'.$id);
        $this->assertResponseStatusCodeSame(403);

        $bob->request('DELETE', '/api/registrations/'.$id);
        $this->assertResponseStatusCodeSame(403);
    }

    public function testRegistrationsRequireAuthentication(): void
    {
        static::createClient()->request('GET', '/api/registrations');

        $this->assertResponseStatusCodeSame(401);
    }
}
