<?php

namespace App\Tests\Api;

use App\Entity\Event;
use App\Enum\RegistrationStatus;
use App\Message\GenerateTicket;
use App\Registration\RegistrationService;
use App\Tests\Fake\FakePaymentGateway;

/** Ticket 2 : paiement et webhook Stripe. */
final class PaymentTest extends ApiTestCase
{
    private const SECRET = 'whsec_factice_pour_les_tests';

    public function testPaidEventCreatesPendingRegistrationThatTakesAPlace(): void
    {
        [$registration, $event] = $this->registerToPaidEvent();

        self::assertSame('pending_payment', $registration['status']);
        self::assertStringStartsWith('https://checkout.stripe.test/', $registration['checkoutUrl']);

        $this->createUser('bob@eventflow.test');
        $this->register($this->createAuthenticatedClient('bob@eventflow.test'), $event);
        $this->assertResponseStatusCodeSame(409);
    }

    public function testPaymentOutageGivesAReadableErrorAndFreesThePlace(): void
    {
        $this->createUser('alice@eventflow.test');
        $event = $this->createEvent(capacity: 1, priceCents: 500);
        $client = $this->createAuthenticatedClient('alice@eventflow.test');
        FakePaymentGateway::$down = true;

        $error = $this->register($client, $event);

        $this->assertResponseStatusCodeSame(503);
        self::assertStringContainsString('paiement', $error['detail']);

        FakePaymentGateway::$down = false;
        $this->register($client, $event);
        $this->assertResponseStatusCodeSame(201);
    }

    public function testWebhookWithInvalidSignatureIsRejected(): void
    {
        [$registration] = $this->registerToPaidEvent();

        $this->sendWebhook($this->payload('evt_1', $registration['id']), 'whsec_un_autre_secret');

        $this->assertResponseStatusCodeSame(400);
        self::assertSame(RegistrationStatus::PendingPayment, $this->findRegistration($registration['id'])->getStatus());
    }

    public function testValidWebhookMarksRegistrationAsPaidOnlyOnce(): void
    {
        [$registration] = $this->registerToPaidEvent();
        $payload = $this->payload('evt_1', $registration['id']);

        $this->sendWebhook($payload);
        $this->assertResponseIsSuccessful();
        // Le message est dans le transport « async » du kernel qui vient de traiter la requête
        $sent = self::getContainer()->get('messenger.transport.async')->getSent();
        self::assertCount(1, $sent);
        self::assertInstanceOf(GenerateTicket::class, $sent[0]->getMessage());

        $paid = $this->findRegistration($registration['id']);
        self::assertSame(RegistrationStatus::Paid, $paid->getStatus());
        $code = $paid->getTicket()?->getCode();

        $this->sendWebhook($payload);
        $this->assertResponseIsSuccessful();
        self::assertCount(0, self::getContainer()->get('messenger.transport.async')->getSent());
        self::assertSame($code, $this->findRegistration($registration['id'])->getTicket()?->getCode());
    }

    public function testPaymentFromAnotherInstallationIsIgnored(): void
    {
        [$registration] = $this->registerToPaidEvent();
        // Même numéro d'inscription, mais session créée par une autre installation du projet
        $payload = str_replace('cs_test_'.$registration['id'], 'cs_test_ailleurs', $this->payload('evt_3', $registration['id']));

        $this->sendWebhook($payload);

        $this->assertResponseIsSuccessful();
        self::assertSame(RegistrationStatus::PendingPayment, $this->findRegistration($registration['id'])->getStatus());
    }

    public function testExpiredCheckoutSessionFreesThePlace(): void
    {
        [$registration] = $this->registerToPaidEvent();

        $this->sendWebhook($this->payload('evt_2', $registration['id'], 'checkout.session.expired', 'unpaid'));

        $this->assertResponseIsSuccessful();
        self::assertSame(RegistrationStatus::Cancelled, $this->findRegistration($registration['id'])->getStatus());
    }

    public function testAbandonedPaymentIsReleasedByMaintenance(): void
    {
        [$registration] = $this->registerToPaidEvent();
        $this->em->getConnection()->executeStatement("UPDATE registration SET expires_at = '2000-01-01 00:00:00'");
        $this->em->clear();

        $released = self::getContainer()->get(RegistrationService::class)->releaseExpired();

        self::assertSame(1, $released);
        self::assertSame(['cs_test_'.$registration['id']], FakePaymentGateway::$expired);
        self::assertSame(RegistrationStatus::Cancelled, $this->findRegistration($registration['id'])->getStatus());
    }

    /** @return array{array<string, mixed>, Event} */
    private function registerToPaidEvent(): array
    {
        $this->createUser('alice@eventflow.test');
        $event = $this->createEvent(capacity: 1, priceCents: 500);
        $registration = $this->register($this->createAuthenticatedClient('alice@eventflow.test'), $event);
        $this->assertResponseStatusCodeSame(201);

        return [$registration, $event];
    }

    private function payload(string $eventId, int $registrationId, string $type = 'checkout.session.completed', string $paymentStatus = 'paid'): string
    {
        return json_encode([
            'id' => $eventId,
            'object' => 'event',
            'type' => $type,
            'data' => ['object' => [
                'id' => 'cs_test_'.$registrationId,
                'object' => 'checkout.session',
                'client_reference_id' => (string) $registrationId,
                'payment_status' => $paymentStatus,
            ]],
        ], \JSON_THROW_ON_ERROR);
    }

    /** Signe le contenu comme le fait Stripe : HMAC-SHA256 de « horodatage.contenu ». */
    private function sendWebhook(string $payload, string $secret = self::SECRET): void
    {
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        static::createClient()->request('POST', '/api/webhooks/stripe', [
            'body' => $payload,
            'headers' => ['Content-Type' => 'application/json', 'Stripe-Signature' => "t=$timestamp,v1=$signature"],
        ]);
    }
}
