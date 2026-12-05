<?php

namespace App\Tests\Api;

use App\Message\GenerateTicket;
use App\MessageHandler\GenerateTicketHandler;

/** Ticket 3 : billet PDF envoyé en asynchrone. */
final class TicketTest extends ApiTestCase
{
    public function testConfirmingARegistrationQueuesTheTicket(): void
    {
        $id = $this->registerAlice();

        $sent = self::getContainer()->get('messenger.transport.async')->getSent();
        self::assertCount(1, $sent);
        $message = $sent[0]->getMessage();
        self::assertInstanceOf(GenerateTicket::class, $message);
        self::assertSame($id, $message->registrationId);
        // Rien n'est envoyé pendant la requête HTTP
        $this->assertEmailCount(0);
    }

    public function testHandlerSendsOneMailWithThePdfEvenIfReplayed(): void
    {
        $id = $this->registerAlice();
        self::ensureKernelShutdown();
        self::bootKernel();
        $handler = self::getContainer()->get(GenerateTicketHandler::class);

        $handler(new GenerateTicket($id));
        $handler(new GenerateTicket($id));

        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        self::assertNotNull($email);
        $this->assertEmailAttachmentCount($email, 1);
        self::assertInstanceOf(\Symfony\Component\Mime\Email::class, $email);
        self::assertStringStartsWith('%PDF', $email->getAttachments()[0]->getBody());
    }

    public function testOnlyTheOwnerCanDownloadTheTicket(): void
    {
        $id = $this->registerAlice();
        $this->createUser('bob@eventflow.test');

        $response = $this->createAuthenticatedClient('alice@eventflow.test')->request('GET', "/api/registrations/$id/ticket");
        $this->assertResponseIsSuccessful();
        self::assertStringStartsWith('%PDF', $response->getContent());

        $this->createAuthenticatedClient('bob@eventflow.test')->request('GET', "/api/registrations/$id/ticket");
        $this->assertResponseStatusCodeSame(403);
    }

    private function registerAlice(): int
    {
        $this->createUser('alice@eventflow.test');
        $registration = $this->register($this->createAuthenticatedClient('alice@eventflow.test'), $this->createEvent());
        $this->assertResponseStatusCodeSame(201);

        return $registration['id'];
    }
}
