<?php

namespace App\Tests\Api;

use ApiPlatform\Test\Client;

/** Bonus A : contrôle des billets à l'entrée. */
final class ScanTest extends ApiTestCase
{
    public function testATicketIsValidOnlyOnce(): void
    {
        $code = $this->ticketCodeForAlice();
        $scanner = $this->scanner();

        $first = $this->scan($scanner, $code);
        $this->assertResponseIsSuccessful();
        self::assertSame('valid', $first['result']);
        self::assertSame('alice@eventflow.test', $first['holderEmail']);

        $second = $this->scan($scanner, $code);
        self::assertSame('already_used', $second['result']);
        self::assertSame($first['firstScanAt'], $second['firstScanAt']);
    }

    public function testUnknownCodeIsReported(): void
    {
        $result = $this->scan($this->scanner(), '00000000-0000-4000-8000-000000000000');

        self::assertSame('unknown', $result['result']);
    }

    public function testSimpleMemberCannotScan(): void
    {
        $code = $this->ticketCodeForAlice();

        $this->scan($this->createAuthenticatedClient('alice@eventflow.test'), $code);

        $this->assertResponseStatusCodeSame(403);
    }

    public function testAdminCanScan(): void
    {
        $code = $this->ticketCodeForAlice();
        $this->createUser('admin@eventflow.test', roles: ['ROLE_ADMIN']);

        $result = $this->scan($this->createAuthenticatedClient('admin@eventflow.test'), $code);

        self::assertSame('valid', $result['result']);
    }

    public function testAUsedTicketCannotBeCancelled(): void
    {
        $code = $this->ticketCodeForAlice();
        $this->scan($this->scanner(), $code);
        $alice = $this->createAuthenticatedClient('alice@eventflow.test');
        $id = $alice->request('GET', '/api/registrations')->toArray()['member'][0]['id'];

        $alice->request('DELETE', '/api/registrations/'.$id);

        $this->assertResponseStatusCodeSame(409);
    }

    private function ticketCodeForAlice(): string
    {
        $this->createUser('alice@eventflow.test');
        $registration = $this->register($this->createAuthenticatedClient('alice@eventflow.test'), $this->createEvent());
        $this->assertResponseStatusCodeSame(201);

        return (string) $this->findRegistration($registration['id'])->getTicket()?->getCode();
    }

    private function scanner(): Client
    {
        $this->createUser('porte@eventflow.test', roles: ['ROLE_SCANNER']);

        return $this->createAuthenticatedClient('porte@eventflow.test');
    }

    /** @return array<string, mixed> */
    private function scan(Client $client, string $code): array
    {
        return $client->request('POST', '/api/tickets/scan', ['json' => ['code' => $code]])->toArray(false);
    }
}
